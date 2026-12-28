<?php

declare(strict_types=1);

const EVENT_XML_NAMESPACE = 'urn:smtp-violation';

/**
 * Get a direct child element from the expected XML namespace.
 */
function eventXmlChild(
    SimpleXMLElement $parent,
    string $name
): ?SimpleXMLElement {
    $children = $parent->children(EVENT_XML_NAMESPACE);
    $element = $children->{$name};

    if ($element === null || count($element) === 0 && trim((string) $element) === '') {
        // An empty element is still a valid element.
        $matches = $children->xpath('./*[local-name()="' . $name . '"]');

        if ($matches === false || $matches === []) {
            return null;
        }

        return $matches[0];
    }

    return $element;
}

/**
 * Read a text value.
 *
 * Empty and missing XML elements become NULL.
 */
function eventXmlText(
    ?SimpleXMLElement $parent,
    string $name
): ?string {
    if ($parent === null) {
        return null;
    }

    $element = eventXmlChild($parent, $name);

    if ($element === null) {
        return null;
    }

    $value = trim((string) $element);

    return $value === '' ? null : $value;
}

/**
 * Read a numeric value without losing decimal precision.
 *
 * Returns a string suitable for PostgreSQL numeric columns.
 */
function eventXmlNumber(
    ?SimpleXMLElement $parent,
    string $name
): ?string {
    $value = eventXmlText($parent, $name);

    if ($value === null) {
        return null;
    }

    if (!is_numeric($value)) {
        throw new RuntimeException(
            sprintf('XML element %s contains an invalid number: %s', $name, $value)
        );
    }

    return $value;
}

/**
 * Read an integer value.
 */
function eventXmlInteger(
    ?SimpleXMLElement $parent,
    string $name
): ?int {
    $value = eventXmlText($parent, $name);

    if ($value === null) {
        return null;
    }

    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
        throw new RuntimeException(
            sprintf('XML element %s contains an invalid integer: %s', $name, $value)
        );
    }

    return (int) $value;
}

/**
 * Read a boolean value.
 *
 * Unknown values are rejected instead of being guessed.
 */
function eventXmlBoolean(
    ?SimpleXMLElement $parent,
    string $name
): ?bool {
    $value = eventXmlText($parent, $name);

    if ($value === null) {
        return null;
    }

    return match (strtolower($value)) {
        'true', '1' => true,
        'false', '0' => false,
        default => throw new RuntimeException(
            sprintf('XML element %s contains an invalid boolean: %s', $name, $value)
        ),
    };
}

/**
 * Read repeated child elements.
 */
function eventXmlChildren(
    ?SimpleXMLElement $parent,
    string $name
): array {
    if ($parent === null) {
        return [];
    }

    $matches = $parent->children(EVENT_XML_NAMESPACE)->{$name};

    $result = [];

    foreach ($matches as $element) {
        $result[] = $element;
    }

    return $result;
}

/**
 * Parse one XML event.
 *
 * The returned structure follows the current PostgreSQL schema.
 */
function parseEventXml(string $xmlContent): array
{
    if (trim($xmlContent) === '') {
        throw new RuntimeException('XML document is empty.');
    }

    $previousErrorMode = libxml_use_internal_errors(true);
    libxml_clear_errors();

    try {
        $xml = simplexml_load_string(
            $xmlContent,
            SimpleXMLElement::class,
            LIBXML_NONET | LIBXML_NOBLANKS
        );

        if ($xml === false) {
            $messages = [];

            foreach (libxml_get_errors() as $error) {
                $messages[] = trim($error->message);
            }

            throw new RuntimeException(
                'XML parsing failed: ' . implode('; ', $messages)
            );
        }

        if ($xml->getName() !== 'Record') {
            throw new RuntimeException(
                'Unexpected XML root element: ' . $xml->getName()
            );
        }

        $namespaces = $xml->getDocNamespaces();
        $defaultNamespace = $namespaces[''] ?? null;

        if ($defaultNamespace !== EVENT_XML_NAMESPACE) {
            throw new RuntimeException(
                'Unexpected XML namespace: ' . ($defaultNamespace ?? 'none')
            );
        }

        $recordInfo = eventXmlChild($xml, 'RecordInfo');
        $vehicleInfo = eventXmlChild($xml, 'VehicleInfo');
        $trackBase = eventXmlChild($xml, 'TrackBaseMeasurements');

        $wheelBaseMeasurements = eventXmlChild(
            $xml,
            'WheelBaseMeasurements'
        );

        $groupMeasurements = eventXmlChild($xml, 'GroupMeasurements');
        $lengthMeasurements = eventXmlChild($xml, 'LengthMeasurements');
        $widthMeasurements = eventXmlChild($xml, 'WidthMeasurements');
        $heightMeasurements = eventXmlChild($xml, 'HeightMeasurements');

        /*
         * Main event fields.
         */
        $event = [
            'raw_xml' => $xmlContent,
            'xml_hash' => hash('sha256', $xmlContent),

            // RecordInfo
            'pvk_code' => eventXmlText($recordInfo, 'PvkCode'),
            'platform_id' => eventXmlText($recordInfo, 'PlatformId'),
            'equipment_name' => eventXmlText($recordInfo, 'EquipmentName'),
            'equipment_serial_number' => eventXmlText(
                $recordInfo,
                'EquipmentSerialNumber'
            ),
            'place' => eventXmlText($recordInfo, 'Place'),
            'highway_name' => eventXmlText($recordInfo, 'HighwayName'),
            'highway_code' => eventXmlText($recordInfo, 'HighwayCode'),

            'latitude' => eventXmlNumber(
                eventXmlChild($recordInfo, 'PvkCoordinates'),
                'Latitude'
            ),
            'longitude' => eventXmlNumber(
                eventXmlChild($recordInfo, 'PvkCoordinates'),
                'Longitude'
            ),

            'certificate_statement_such_measurement_number' =>
                eventXmlText(
                    $recordInfo,
                    'CertificateStatementSuchMeasurementNumber'
                ),
            'certificate_statement_such_measurement_date' =>
                eventXmlText(
                    $recordInfo,
                    'CertificateStatementSuchMeasurementDate'
                ),
            'certificate_statement_such_measurement_registration_number' =>
                eventXmlText(
                    $recordInfo,
                    'CertificateStatementSuchMeasurementRegistrationNumber'
                ),
            'checking_doc_number' => eventXmlText(
                $recordInfo,
                'CheckingDocNumber'
            ),
            'checking_certificate_date' => eventXmlText(
                $recordInfo,
                'CheckingCertificateDate'
            ),
            'checking_valid' => eventXmlText(
                $recordInfo,
                'CheckingValid'
            ),
            'violation_title' => eventXmlText(
                $recordInfo,
                'ViolationTitle'
            ),
            'id_betamount' => eventXmlText(
                $recordInfo,
                'IDBetamount'
            ),
            'excess_fact_date' => eventXmlText(
                $recordInfo,
                'ExcessFactDate'
            ),

            // VehicleInfo
            'track_state_number' => eventXmlText(
                $vehicleInfo,
                'TrackStateNumber'
            ),
            'rear_state_number' => eventXmlText(
                $vehicleInfo,
                'RearStateNumber'
            ),
            'track_category' => eventXmlText(
                $vehicleInfo,
                'TrackCategory'
            ),
            'track_type' => eventXmlText(
                $vehicleInfo,
                'TrackType'
            ),
            'track_axes' => eventXmlInteger(
                $vehicleInfo,
                'TrackAxes'
            ),

            // TrackBaseMeasurements
            'track_gross_weight' => eventXmlNumber(
                $trackBase,
                'TrackGrossWeight'
            ),
            'measured_track_gross_weight' => eventXmlNumber(
                $trackBase,
                'MeasuredTrackGrossWeight'
            ),
            'norm_gross_weight' => eventXmlNumber(
                $trackBase,
                'NormGrossWeight'
            ),
            'weight_sign' => eventXmlBoolean(
                $trackBase,
                'WeightSign'
            ),
            'thrust_sign' => eventXmlBoolean(
                $trackBase,
                'ThrustSign'
            ),

            // Speed
            'speed' => eventXmlNumber($xml, 'Speed'),

            // LengthMeasurements
            'length_sign' => eventXmlBoolean(
                $lengthMeasurements,
                'LengthSign'
            ),
            'track_length' => eventXmlNumber(
                $lengthMeasurements,
                'TrackLength'
            ),
            'norm_length' => eventXmlNumber(
                $lengthMeasurements,
                'NormLength'
            ),
            'difference_track_norm_length' => eventXmlNumber(
                $lengthMeasurements,
                'DifferenceTrackNormLength'
            ),
            'measured_track_length' => eventXmlNumber(
                $lengthMeasurements,
                'MeasuredTrackLength'
            ),

            // WidthMeasurements
            'width_sign' => eventXmlBoolean(
                $widthMeasurements,
                'WidthSign'
            ),
            'track_width' => eventXmlNumber(
                $widthMeasurements,
                'TrackWidth'
            ),
            'norm_width' => eventXmlNumber(
                $widthMeasurements,
                'NormWidth'
            ),
            'difference_track_norm_width' => eventXmlNumber(
                $widthMeasurements,
                'DifferenceTrackNormWidth'
            ),
            'measured_track_width' => eventXmlNumber(
                $widthMeasurements,
                'MeasuredTrackWidth'
            ),

            // HeightMeasurements
            'height_sign' => eventXmlBoolean(
                $heightMeasurements,
                'HeightSign'
            ),
            // The source XML element is intentionally named TrackWHeight.
            'track_height' => eventXmlNumber(
                $heightMeasurements,
                'TrackWHeight'
            ),
            'norm_height' => eventXmlNumber(
                $heightMeasurements,
                'NormHeight'
            ),
            'difference_track_norm_height' => eventXmlNumber(
                $heightMeasurements,
                'DifferenceTrackNormHeight'
            ),
            'measured_track_height' => eventXmlNumber(
                $heightMeasurements,
                'MeasuredTrackHeight'
            ),
        ];

        /*
         * Repeated thrust / axis measurements.
         */
        $axisMeasurements = [];

        foreach (eventXmlChildren($trackBase, 'Thrust') as $thrust) {
            $axisMeasurements[] = [
                'axis_number' => eventXmlInteger(
                    $thrust,
                    'AxisNumber'
                ),
                'group_number' => eventXmlInteger(
                    $thrust,
                    'GroupNumber'
                ),
                'norm_thrust' => eventXmlNumber(
                    $thrust,
                    'NormThrust'
                ),
                'track_thrust' => eventXmlNumber(
                    $thrust,
                    'TrackThrust'
                ),
                'measured_thrust' => eventXmlNumber(
                    $thrust,
                    'MeasuredThrust'
                ),
                'difference_norm_track_thrust' => eventXmlNumber(
                    $thrust,
                    'DifferenceNormTrackThrust'
                ),
                'track_wheels' => eventXmlNumber(
                    $thrust,
                    'TrackWheels'
                ),
                'track_wheels_ex' => eventXmlText(
                    $thrust,
                    'TrackWheelsEx'
                ),
            ];
        }

        /*
         * Repeated wheelbase measurements.
         */
        $wheelbaseRows = [];

        foreach (
            eventXmlChildren($wheelBaseMeasurements, 'WheelBase')
            as $wheelBase
        ) {
            $wheelbaseRows[] = [
                'wheelbase_number' => eventXmlInteger(
                    $wheelBase,
                    'WheelBaseNumber'
                ),
                'track_wheel_base' => eventXmlNumber(
                    $wheelBase,
                    'TrackWheelBase'
                ),
                // NormWheelBase can contain a range, e.g. "130-180".
                'norm_wheel_base' => eventXmlText(
                    $wheelBase,
                    'NormWheelBase'
                ),
                'measured_wheel_base' => eventXmlNumber(
                    $wheelBase,
                    'MeasuredWheelBase'
                ),
            ];
        }

        /*
         * Group measurements.
         */
        $groupRow = null;

        if ($groupMeasurements !== null) {
            $groupRow = [
                'group_number' => eventXmlInteger(
                    $groupMeasurements,
                    'GroupNumber'
                ),
                'group_wheels_ex' => eventXmlText(
                    $groupMeasurements,
                    'GroupWheelsEx'
                ),
                'group_axis_num' => eventXmlInteger(
                    $groupMeasurements,
                    'GroupAxisNum'
                ),
                'group_axis_intervals' => eventXmlText(
                    $groupMeasurements,
                    'GroupAxisIntervals'
                ),
                'load_group_fact' => eventXmlNumber(
                    $groupMeasurements,
                    'LoadGroupFact'
                ),
                'measured_load_group_fact' => eventXmlNumber(
                    $groupMeasurements,
                    'MeasuredLoadGroupFact'
                ),
                'load_group_norm' => eventXmlNumber(
                    $groupMeasurements,
                    'LoadGroupNorm'
                ),
            ];
        }

        return [
            'event' => $event,
            'axis_measurements' => $axisMeasurements,
            'wheelbase_measurements' => $wheelbaseRows,
            'group_measurements' => $groupRow,
        ];
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);
    }
}
