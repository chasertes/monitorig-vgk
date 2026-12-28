<?php
declare(strict_types=1);

/**
 * PostgreSQL migration runner.
 *
 * Applies pending SQL migrations in alphabetical order.
 * Each migration is executed inside its own transaction.
 */

require_once __DIR__ . '/../config/database.php';

const MIGRATIONS_DIRECTORY = __DIR__ . '/../database/migrations';

function get_migration_description(string $sql, string $version): string
{
    if (
        preg_match(
            '/^\s*--\s*Description:\s*(.+)$/mi',
            $sql,
            $matches
        ) === 1
    ) {
        return trim($matches[1]);
    }

    return $version;
}

function get_migration_files(): array
{
    $files = glob(MIGRATIONS_DIRECTORY . '/*.sql');

    if ($files === false) {
        throw new RuntimeException('Failed to read migrations directory.');
    }

    sort($files, SORT_STRING);

    return $files;
}

function run_migrations(PDO $pdo): void
{
    // Acquire a PostgreSQL session-level advisory lock.
    $lockStatement = $pdo->query(
        'SELECT pg_try_advisory_lock(742891, 1)'
    );

    $lockAcquired = $lockStatement->fetchColumn();

    if (!in_array($lockAcquired, [true, 1, '1', 't'], true)) {
        throw new RuntimeException(
            'Another migration process is already running.'
        );
    }

    try {
        // Create migration history table if it does not exist.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) PRIMARY KEY,
                description TEXT NOT NULL,
                applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $files = get_migration_files();

        if ($files === []) {
            echo "No migration files found.\n";
            return;
        }

        $checkStatement = $pdo->prepare(
            'SELECT 1
             FROM schema_migrations
             WHERE version = :version'
        );

        $registerStatement = $pdo->prepare(
            'INSERT INTO schema_migrations (version, description)
             VALUES (:version, :description)'
        );

        $appliedCount = 0;
        $skippedCount = 0;

        foreach ($files as $file) {
            $filename = basename($file);

            if (
                preg_match(
                    '/^([0-9]+_[a-zA-Z0-9_-]+)\.sql$/',
                    $filename,
                    $matches
                ) !== 1
            ) {
                throw new RuntimeException(
                    "Invalid migration filename: {$filename}"
                );
            }

            $version = $matches[1];

            $checkStatement->execute([
                'version' => $version,
            ]);

            if ($checkStatement->fetchColumn() !== false) {
                echo "[SKIP] {$version} — already applied\n";
                $skippedCount++;
                continue;
            }

            $sql = file_get_contents($file);

            if ($sql === false || trim($sql) === '') {
                throw new RuntimeException(
                    "Migration file is empty or unreadable: {$filename}"
                );
            }

            $description = get_migration_description($sql, $version);

            echo "[RUN]  {$version} — {$description}\n";

            $pdo->beginTransaction();

            try {
                $pdo->exec($sql);

                $registerStatement->execute([
                    'version' => $version,
                    'description' => $description,
                ]);

                $pdo->commit();

                echo "[OK]   {$version}\n";
                $appliedCount++;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw new RuntimeException(
                    "Migration failed: {$version}. "
                    . $exception->getMessage(),
                    0,
                    $exception
                );
            }
        }

        echo "\nMigration summary:\n";
        echo "Applied: {$appliedCount}\n";
        echo "Skipped: {$skippedCount}\n";
    } finally {
        // Release the advisory lock.
        $pdo->query(
            'SELECT pg_advisory_unlock(742891, 1)'
        );
    }
}

try {
    $pdo = create_database_connection();

    echo "Database migration started.\n\n";

    run_migrations($pdo);

    echo "\nDatabase migration completed.\n";

    exit(0);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "\nDatabase migration failed:\n"
        . $exception->getMessage()
        . "\n"
    );

    exit(1);
}
