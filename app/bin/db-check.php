<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = create_database_connection();

    $statement = $pdo->query(
        'SELECT
            current_database() AS database_name,
            current_user AS database_user,
            current_timestamp AS server_time,
            version() AS server_version'
    );

    $result = $statement->fetch();

    echo "Database connection: OK\n";
    echo "Database: {$result['database_name']}\n";
    echo "User: {$result['database_user']}\n";
    echo "Server time: {$result['server_time']}\n";
    echo "Server version: {$result['server_version']}\n";

    exit(0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Database connection: FAILED\n"
        . $exception->getMessage()
        . "\n"
    );

    exit(1);
}
