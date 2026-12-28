<?php
declare(strict_types=1);

/**
 * PostgreSQL connection factory.
 *
 * Connection parameters are read from environment variables.
 */

function create_database_connection(): PDO
{
    $requiredVariables = [
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASS',
    ];

    $config = [];

    foreach ($requiredVariables as $variable) {
        $value = getenv($variable);

        if ($value === false || $value === '') {
            throw new RuntimeException(
                "Required environment variable is missing: {$variable}"
            );
        }

        $config[$variable] = $value;
    }

    $port = filter_var(
        $config['DB_PORT'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 65535,
            ],
        ]
    );

    if ($port === false) {
        throw new RuntimeException('Invalid DB_PORT value.');
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s',
        $config['DB_HOST'],
        $port,
        $config['DB_NAME']
    );

    return new PDO(
        $dsn,
        $config['DB_USER'],
        $config['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
