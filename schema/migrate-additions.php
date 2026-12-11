<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = (require dirname(__DIR__).'/config.php')['database'];
if ($config['name'] !== 'counsel_php') {
    throw new RuntimeException('This additive migration is restricted to the counsel_php replacement database.');
}

$db = new PDO(
    'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['name'].';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

$reviewTable = $db->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE = \'BASE TABLE\'');
$reviewTable->execute(['lawyer_reviews']);
if ((int) $reviewTable->fetchColumn() !== 1) {
    throw new RuntimeException('Required lawyer_reviews table is missing; no migration was applied.');
}

$userTable = $db->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND TABLE_TYPE = \'BASE TABLE\'');
$userTable->execute(['users']);
if ((int) $userTable->fetchColumn() !== 1) {
    throw new RuntimeException('Required users table is missing; no migration was applied.');
}

$userVersionColumn = $db->prepare('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
$userVersionColumn->execute(['users', 'auth_version']);
$versionDefinition = $userVersionColumn->fetch(PDO::FETCH_ASSOC);
if ($versionDefinition === false) {
    $rememberColumn = $db->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $rememberColumn->execute(['users', 'remember_token']);
    if ((int) $rememberColumn->fetchColumn() !== 1) {
        throw new RuntimeException('Required users.remember_token column is missing; no migration was applied.');
    }
    $db->exec('ALTER TABLE users ADD COLUMN auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1 AFTER remember_token');
} elseif ($versionDefinition['COLUMN_TYPE'] !== 'bigint unsigned'
    || $versionDefinition['IS_NULLABLE'] !== 'NO'
    || (string) $versionDefinition['COLUMN_DEFAULT'] !== '1') {
    throw new RuntimeException('users.auth_version exists with an incompatible schema.');
}

$visibilityColumn = $db->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
$visibilityColumn->execute(['lawyer_reviews', 'is_visible']);
if ((int) $visibilityColumn->fetchColumn() === 0) {
    $db->exec('ALTER TABLE lawyer_reviews ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER rating');
}

$db->exec('CREATE TABLE IF NOT EXISTS lawyer_availability (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lawyer_id BIGINT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY lawyer_availability_lawyer_weekday_unique (lawyer_id, weekday),
    CONSTRAINT lawyer_availability_lawyer_id_foreign
        FOREIGN KEY (lawyer_id) REFERENCES lawyers (id) ON DELETE CASCADE,
    CONSTRAINT lawyer_availability_weekday_check CHECK (weekday BETWEEN 0 AND 6),
    CONSTRAINT lawyer_availability_time_check CHECK (start_time < end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$requiredColumns = ['lawyer_id', 'weekday', 'start_time', 'end_time'];
$columnQuery = $db->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$columnQuery->execute(['lawyer_availability']);
$actualColumns = $columnQuery->fetchAll(PDO::FETCH_COLUMN);
if (array_diff($requiredColumns, $actualColumns) !== []) {
    throw new RuntimeException('lawyer_availability exists with an incompatible schema.');
}

echo "Additive schema migration applied successfully.\n";
