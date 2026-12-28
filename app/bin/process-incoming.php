<?php

declare(strict_types=1);

/**
 * Incoming ZIP processor.
 *
 * Current stage:
 * - Scan INPUT_DIR for ZIP archives.
 * - Open archives without extracting files to disk.
 * - Find exactly one XML document in each archive.
 * - Read and parse XML.
 * - Calculate SHA-256 of the original XML.
 * - Return parsed data as JSON.
 *
 * No database writes, whitelist filtering, archive moves or deletions.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../lib/xml-parser.php';

/**
 * Print JSON response.
 */
function output(array $data): void
{
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_PRETTY_PRINT
        | JSON_INVALID_UTF8_SUBSTITUTE
    ) . PHP_EOL;
}

/**
 * Stop execution with an error.
 */
function fail(string $message, int $exitCode = 1): never
{
    output([
        'status' => 'error',
        'message' => $message,
    ]);

    exit($exitCode);
}

/**
 * Resolve and validate input directory.
 */
function getInputDirectory(): string
{
    $directory = getenv('INPUT_DIR');

    if ($directory === false || trim($directory) === '') {
        fail('Environment variable INPUT_DIR is not configured.');
    }

    $resolved = realpath($directory);

    if ($resolved === false || !is_dir($resolved)) {
        fail('Input directory does not exist or is not accessible.');
    }

    if (!is_readable($resolved)) {
        fail('Input directory is not readable.');
    }

    return $resolved;
}

/**
 * Find ZIP archives in the input directory.
 */
function scanArchives(string $directory): array
{
    $entries = scandir($directory);

    if ($entries === false) {
        fail('Failed to read input directory.');
    }

    $archives = [];

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $entry;

        if (is_link($path) || !is_file($path)) {
            continue;
        }

        if (strtolower(pathinfo($entry, PATHINFO_EXTENSION)) !== 'zip') {
            continue;
        }

        if (!is_readable($path)) {
            $archives[] = [
                'name' => $entry,
                'status' => 'error',
                'message' => 'Archive is not readable.',
            ];

            continue;
        }

        $archives[] = [
            'name' => $entry,
            'path' => $path,
        ];
    }

    usort(
        $archives,
        static fn(array $a, array $b): int =>
            strnatcasecmp($a['name'], $b['name'])
    );

    return $archives;
}

/**
 * Process one ZIP archive.
 */
function processArchive(string $path, string $name): array
{
    $zip = new ZipArchive();

    $openResult = $zip->open($path, ZipArchive::RDONLY);

    if ($openResult !== true) {
        return [
            'name' => $name,
            'status' => 'error',
            'message' => 'Failed to open ZIP archive.',
            'zip_error_code' => $openResult,
        ];
    }

    try {
        $xmlEntries = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if ($entryName === false) {
                continue;
            }

            if (str_ends_with($entryName, '/')) {
                continue;
            }

            if (
                strtolower(pathinfo($entryName, PATHINFO_EXTENSION))
                === 'xml'
            ) {
                $xmlEntries[] = $entryName;
            }
        }

        if (count($xmlEntries) !== 1) {
            return [
                'name' => $name,
                'status' => 'error',
                'message' => 'ZIP archive must contain exactly one XML document.',
                'xml_count' => count($xmlEntries),
                'xml_files' => $xmlEntries,
            ];
        }

        $xmlFileName = $xmlEntries[0];

        $xmlContent = $zip->getFromName($xmlFileName);

        if ($xmlContent === false) {
            return [
                'name' => $name,
                'status' => 'error',
                'message' => 'Failed to read XML document from ZIP archive.',
                'xml_file' => $xmlFileName,
            ];
        }

        if (trim($xmlContent) === '') {
            return [
                'name' => $name,
                'status' => 'error',
                'message' => 'XML document is empty.',
                'xml_file' => $xmlFileName,
            ];
        }

        try {
            $parsed = parseEventXml($xmlContent);
        } catch (Throwable $exception) {
            return [
                'name' => $name,
                'status' => 'error',
                'message' => 'XML parsing failed.',
                'xml_file' => $xmlFileName,
                'details' => $exception->getMessage(),
            ];
        }

        /*
         * raw_xml is retained by the parser for future database insertion.
         * It is omitted from diagnostic JSON to avoid printing entire XML.
         */
        $event = $parsed['event'];
        unset($event['raw_xml']);

        return [
            'name' => $name,
            'status' => 'ok',
            'xml_file' => $xmlFileName,
            'xml_size_bytes' => strlen($xmlContent),
            'xml_hash' => $parsed['event']['xml_hash'],
            'event' => $event,
            'axis_measurements' => $parsed['axis_measurements'],
            'wheelbase_measurements' => $parsed['wheelbase_measurements'],
            'group_measurements' => $parsed['group_measurements'],
        ];
    } finally {
        $zip->close();
    }
}

/*
 * Main execution.
 */

if (!class_exists(ZipArchive::class)) {
    fail('PHP ZipArchive extension is not available.');
}

if (!function_exists('simplexml_load_string')) {
    fail('PHP SimpleXML extension is not available.');
}

$inputDirectory = getInputDirectory();
$archives = scanArchives($inputDirectory);

$results = [];

foreach ($archives as $archive) {
    if (
        isset($archive['status'])
        && $archive['status'] === 'error'
    ) {
        $results[] = $archive;
        continue;
    }

    try {
        $results[] = processArchive(
            $archive['path'],
            $archive['name']
        );
    } catch (Throwable $exception) {
        $results[] = [
            'name' => $archive['name'],
            'status' => 'error',
            'message' => 'Unexpected processing error.',
            'details' => $exception->getMessage(),
        ];
    }
}

$successCount = 0;
$errorCount = 0;

foreach ($results as $result) {
    if ($result['status'] === 'ok') {
        $successCount++;
    } else {
        $errorCount++;
    }
}

output([
    'status' => $errorCount === 0 ? 'ok' : 'completed_with_errors',
    'input_directory' => $inputDirectory,
    'archives_found' => count($archives),
    'processed' => count($results),
    'successful' => $successCount,
    'errors' => $errorCount,
    'archives' => $results,
]);

exit($errorCount > 0 ? 1 : 0);
