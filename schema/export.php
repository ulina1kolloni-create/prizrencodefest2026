<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = (require dirname(__DIR__).'/config.php')['database'];
if ($config['name'] !== 'counsel_php') {
    throw new RuntimeException('Schema export is restricted to the counsel_php replacement database.');
}

$db = new PDO(
    'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['name'].';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

$tables = $db->query('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
$export = "-- Sanitized schema-only export generated from counsel_php metadata.\n"
    ."-- No row data, credentials, API keys, or AUTO_INCREMENT counters are included.\n"
    ."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

foreach ($tables as $table) {
    if (! is_string($table) || ! preg_match('/\A[a-zA-Z0-9_]+\z/', $table)) {
        throw new RuntimeException('Unexpected table identifier in schema metadata.');
    }
    $quoted = '`'.str_replace('`', '``', $table).'`';
    $statement = $db->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_ASSOC);
    if ($statement === false || ! is_string($statement['Create Table'] ?? null)) {
        throw new RuntimeException('Unable to read a table definition.');
    }
    $create = preg_replace('/\sAUTO_INCREMENT=\d+/i', '', $statement['Create Table']);
    $export .= $create.";\n\n";
}

$export .= "SET FOREIGN_KEY_CHECKS = 1;\n";
if (preg_match('/^\s*(?:INSERT|REPLACE)\s+/im', $export)) {
    throw new RuntimeException('A schema export must not contain data statements.');
}

$destination = dirname(__DIR__).'/database/schema.sql';
if (file_put_contents($destination, $export, LOCK_EX) === false) {
    throw new RuntimeException('Unable to write database/schema.sql.');
}

echo 'Wrote schema-only export for '.count($tables)." tables to database/schema.sql.\n";
