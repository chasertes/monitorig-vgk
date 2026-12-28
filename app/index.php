<?php
echo "PHP: " . phpversion() . "<br>";
echo "xmlstarlet: " . shell_exec("xmlstarlet --version") . "<br>";
echo "unzip: " . strtok(shell_exec("unzip -v"), "\n") . "<br>";

try {
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME'));
    $pdo = new PDO($dsn, getenv('DB_USER'), getenv('DB_PASS'));
    echo "PostgreSQL: Connected successfully!";
} catch (PDOException $e) {
    echo "PostgreSQL Error: " . $e->getMessage();
}
