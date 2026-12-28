<?php

declare(strict_types=1);

/**
 * Normalize a Russian vehicle registration plate.
 *
 * Returns NULL for an empty value.
 * Throws InvalidArgumentException for an invalid plate.
 */
function whitelistNormalizePlate(string $value): ?string
{
    $value = trim($value);

    if ($value === '') {
        return null;
    }

    if (preg_match('//u', $value) !== 1) {
        throw new InvalidArgumentException(
            'Registration plate contains invalid UTF-8.'
        );
    }

    // Remove spaces and hyphens.
    $value = preg_replace('/[\s\p{Z}-]+/u', '', $value);

    if ($value === null) {
        throw new InvalidArgumentException(
            'Failed to normalize registration plate.'
        );
    }

    // Convert Cyrillic lowercase letters to uppercase.
    $value = strtr(
        $value,
        'абвгдеёжзийклмнопрстуфхцчшщъыьэюя',
        'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ'
    );

    // Convert Latin letters to uppercase.
    $value = strtoupper($value);

    // Replace visually identical Latin letters with Cyrillic ones.
    $value = strtr(
        $value,
        [
            'A' => 'А',
            'B' => 'В',
            'E' => 'Е',
            'K' => 'К',
            'M' => 'М',
            'H' => 'Н',
            'O' => 'О',
            'P' => 'Р',
            'C' => 'С',
            'T' => 'Т',
            'Y' => 'У',
            'X' => 'Х',
        ]
    );

    // Validate the supported Russian registration plate format.
    if (
        preg_match(
            '/^[АВЕКМНОРСТУХ][0-9]{3}[АВЕКМНОРСТУХ]{2}[0-9]{2,3}$/uD',
            $value
        ) !== 1
    ) {
        throw new InvalidArgumentException(
            sprintf('Invalid Russian registration plate: %s', $value)
        );
    }

    return $value;
}

/**
 * Load and normalize the whitelist file.
 *
 * Invalid entries are logged as warnings and skipped.
 * Failure to read the file is a fatal error for the caller.
 *
 * @return array<string, true>
 */
function whitelistLoad(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException(
            sprintf('Whitelist file is not readable: %s', $path)
        );
    }

    $content = file_get_contents($path);

    if ($content === false) {
        throw new RuntimeException(
            sprintf('Failed to read whitelist file: %s', $path)
        );
    }

    if (preg_match('//u', $content) !== 1) {
        throw new RuntimeException(
            sprintf('Whitelist file is not valid UTF-8: %s', $path)
        );
    }

    $plates = [];
    $lines = preg_split('/\r\n|\n|\r/', $content);

    if ($lines === false) {
        throw new RuntimeException(
            'Failed to split whitelist file into lines.'
        );
    }

    foreach ($lines as $index => $line) {
        $lineNumber = $index + 1;
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        try {
            $plate = whitelistNormalizePlate($line);
        } catch (InvalidArgumentException $exception) {
            error_log(
                sprintf(
                    'Whitelist warning: invalid entry at line %d: %s',
                    $lineNumber,
                    $exception->getMessage()
                )
            );

            continue;
        }

        if ($plate !== null) {
            $plates[$plate] = true;
        }
    }

    return $plates;
}

/**
 * Determine whether an event must be excluded.
 *
 * The event is excluded only when:
 * 1. At least one registration plate matches the whitelist.
 * 2. At least one violation flag is strictly TRUE.
 *
 * Empty registration plates are ignored.
 *
 * @param array<string, mixed> $event Parsed event data.
 * @param array<string, true> $whitelist Normalized whitelist.
 */
function whitelistShouldExcludeEvent(
    array $event,
    array $whitelist
): bool {
    $registrationFields = [
        'track_state_number',
        'rear_state_number',
    ];

    $hasMatch = false;

    foreach ($registrationFields as $field) {
        $value = $event[$field] ?? null;

        if ($value === null || trim((string) $value) === '') {
            continue;
        }

        try {
            $plate = whitelistNormalizePlate((string) $value);
        } catch (InvalidArgumentException) {
            // An invalid event plate cannot match the whitelist.
            continue;
        }

        if ($plate !== null && isset($whitelist[$plate])) {
            $hasMatch = true;
            break;
        }
    }

    if (!$hasMatch) {
        return false;
    }

    $violationFields = [
        'weight_sign',
        'thrust_sign',
        'length_sign',
        'width_sign',
        'height_sign',
    ];

    foreach ($violationFields as $field) {
        if (($event[$field] ?? null) === true) {
            return true;
        }
    }

    return false;
}
