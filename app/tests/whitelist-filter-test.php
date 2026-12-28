<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/whitelist-filter.php';

$passed = 0;
$failed = 0;

/**
 * Run one test.
 */
function test(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $result = $callback();

        if ($result !== true) {
            throw new RuntimeException('Test returned false.');
        }

        $passed++;

        echo "[PASS] {$name}" . PHP_EOL;
    } catch (Throwable $exception) {
        $failed++;

        echo "[FAIL] {$name}" . PHP_EOL;
        echo "       {$exception->getMessage()}" . PHP_EOL;
    }
}

/**
 * Assert strict equality.
 */
function assertSameValue(mixed $expected, mixed $actual): bool
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf(
                'Expected %s, got %s.',
                var_export($expected, true),
                var_export($actual, true)
            )
        );
    }

    return true;
}

/**
 * Assert that an exception is thrown.
 */
function assertThrows(
    callable $callback,
    string $exceptionClass
): bool {
    try {
        $callback();
    } catch (Throwable $exception) {
        if ($exception instanceof $exceptionClass) {
            return true;
        }

        throw new RuntimeException(
            sprintf(
                'Expected %s, got %s.',
                $exceptionClass,
                get_class($exception)
            )
        );
    }

    throw new RuntimeException(
        sprintf('Expected exception %s was not thrown.', $exceptionClass)
    );
}

/*
 * Normalization tests.
 */

$normalizationCases = [
    ['А123ВС77', 'А123ВС77'],
    ['а123вс77', 'А123ВС77'],
    ['А123ВС 77', 'А123ВС77'],
    ['А123ВС-77', 'А123ВС77'],
    [' А123ВС 77 ', 'А123ВС77'],
    ['A123BC77', 'А123ВС77'],
    ['a123bc77', 'А123ВС77'],
    ['М078КК35', 'М078КК35'],
    ['М078КК 35', 'М078КК35'],
    ['M078KK35', 'М078КК35'],
    ['В001АА50', 'В001АА50'],
];

foreach ($normalizationCases as $index => [$input, $expected]) {
    test(
        sprintf('Normalization case %d: %s', $index + 1, $input),
        static function () use ($input, $expected): bool {
            return assertSameValue(
                $expected,
                whitelistNormalizePlate($input)
            );
        }
    );
}

test(
    'Empty registration plate returns NULL',
    static function (): bool {
        return assertSameValue(
            null,
            whitelistNormalizePlate('   ')
        );
    }
);

test(
    'Invalid registration plate is rejected',
    static function (): bool {
        return assertThrows(
            static fn() => whitelistNormalizePlate('А12ВС77'),
            InvalidArgumentException::class
        );
    }
);

test(
    'Unsupported Latin letter is rejected',
    static function (): bool {
        return assertThrows(
            static fn() => whitelistNormalizePlate('D123BC77'),
            InvalidArgumentException::class
        );
    }
);

/*
 * Whitelist loading tests.
 */

$tempFile = tempnam(sys_get_temp_dir(), 'whitelist-test-');

if ($tempFile === false) {
    throw new RuntimeException(
        'Failed to create temporary whitelist file.'
    );
}

try {
    $content = implode(
        PHP_EOL,
        [
            '# Test whitelist',
            '',
            'М078КК35',
            'A123BC77',
            'м078кк35',
            'INVALID',
            'А123ВС 77',
        ]
    );

    file_put_contents($tempFile, $content);

    $whitelist = whitelistLoad($tempFile);

    test(
        'Whitelist contains normalized entries',
        static function () use ($whitelist): bool {
            return assertSameValue(
                true,
                isset($whitelist['М078КК35'])
            );
        }
    );

    test(
        'Latin plate is normalized in whitelist',
        static function () use ($whitelist): bool {
            return assertSameValue(
                true,
                isset($whitelist['А123ВС77'])
            );
        }
    );

    test(
        'Duplicate whitelist entries are removed',
        static function () use ($whitelist): bool {
            return assertSameValue(
                2,
                count($whitelist)
            );
        }
    );
} finally {
    unlink($tempFile);
}

test(
    'Missing whitelist file causes an exception',
    static function (): bool {
        return assertThrows(
            static fn() => whitelistLoad(
                '/nonexistent/whitelist.txt'
            ),
            RuntimeException::class
        );
    }
);

/*
 * Event exclusion tests.
 */

$whitelist = [
    'М078КК35' => true,
    'А123ВС77' => true,
];

$baseEvent = [
    'track_state_number' => null,
    'rear_state_number' => null,

    'weight_sign' => false,
    'thrust_sign' => false,
    'length_sign' => false,
    'width_sign' => false,
    'height_sign' => false,
];

test(
    'Matching primary plate and violation excludes event',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = 'М078КК35';
        $event['weight_sign'] = true;

        return assertSameValue(
            true,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Matching secondary plate and violation excludes event',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['rear_state_number'] = 'А123ВС77';
        $event['height_sign'] = true;

        return assertSameValue(
            true,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Latin plate in event matches Cyrillic whitelist entry',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = 'M078KK35';
        $event['length_sign'] = true;

        return assertSameValue(
            true,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Matching plate without violations does not exclude event',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = 'М078КК35';

        return assertSameValue(
            false,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Violation without whitelist match does not exclude event',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = 'А111АА77';
        $event['weight_sign'] = true;

        return assertSameValue(
            false,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Empty registration plates do not exclude event',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = null;
        $event['rear_state_number'] = '';

        $event['weight_sign'] = true;

        return assertSameValue(
            false,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Both registration plates are checked',
    static function () use ($baseEvent, $whitelist): bool {
        $event = $baseEvent;

        $event['track_state_number'] = 'А111АА77';
        $event['rear_state_number'] = 'М078КК35';
        $event['thrust_sign'] = true;

        return assertSameValue(
            true,
            whitelistShouldExcludeEvent($event, $whitelist)
        );
    }
);

test(
    'Every violation flag is checked',
    static function () use ($baseEvent, $whitelist): bool {
        $flags = [
            'weight_sign',
            'thrust_sign',
            'length_sign',
            'width_sign',
            'height_sign',
        ];

        foreach ($flags as $flag) {
            $event = $baseEvent;

            $event['track_state_number'] = 'М078КК35';
            $event[$flag] = true;

            if (!whitelistShouldExcludeEvent($event, $whitelist)) {
                throw new RuntimeException(
                    sprintf('Flag %s was not detected.', $flag)
                );
            }
        }

        return true;
    }
);

/*
 * Test summary.
 */

echo PHP_EOL;
echo "Tests passed: {$passed}" . PHP_EOL;
echo "Tests failed: {$failed}" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
