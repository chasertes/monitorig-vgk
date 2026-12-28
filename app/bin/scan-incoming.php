<?php

declare(strict_types=1);

/**
 * Однократное обнаружение ZIP-архивов во входном каталоге.
 *
 * Скрипт только перечисляет файлы. Он не открывает, не перемещает
 * и не удаляет архивы.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only be executed from CLI.\n");
    exit(1);
}

$inputDir = getenv('INPUT_DIR');

if ($inputDir === false || trim($inputDir) === '') {
    fwrite(STDERR, "Environment variable INPUT_DIR is not configured.\n");
    exit(1);
}

if (!is_dir($inputDir)) {
    fwrite(STDERR, "Input directory does not exist: {$inputDir}\n");
    exit(1);
}

if (!is_readable($inputDir)) {
    fwrite(STDERR, "Input directory is not readable: {$inputDir}\n");
    exit(1);
}

$archives = [];

try {
    $directory = new DirectoryIterator($inputDir);

    foreach ($directory as $entry) {
        if ($entry->isDot() || $entry->isLink() || !$entry->isFile()) {
            continue;
        }

        if (strtolower($entry->getExtension()) !== 'zip') {
            continue;
        }

        $archives[] = [
            'name' => $entry->getFilename(),
            'size_bytes' => $entry->getSize(),
            'modified_at' => date('c', $entry->getMTime()),
        ];
    }
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Failed to scan input directory: {$exception->getMessage()}\n"
    );

    exit(1);
}

usort(
    $archives,
    static fn(array $a, array $b): int => strcmp($a['name'], $b['name'])
);

$result = [
    'directory' => $inputDir,
    'count' => count($archives),
    'archives' => $archives,
];

try {
    echo json_encode(
        $result,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} catch (JsonException $exception) {
    fwrite(STDERR, "Failed to encode scan result: {$exception->getMessage()}\n");
    exit(1);
}

exit(0);
