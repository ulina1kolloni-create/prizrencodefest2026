<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc !== 3 || ! filter_var($argv[1], FILTER_VALIDATE_EMAIL) || trim($argv[2]) === '') {
    fwrite(STDERR, "Usage: php schema/create-admin.php email@example.com \"Administrator name\"\n");
    exit(2);
}

$password = getenv('COUNSEL_ADMIN_PASSWORD');
$confirmation = getenv('COUNSEL_ADMIN_PASSWORD_CONFIRM');
if (! is_string($password) || ! is_string($confirmation) || strlen($password) < 12
    || ! hash_equals($password, $confirmation) || str_contains($password, "\0")) {
    throw new RuntimeException('Provide matching COUNSEL_ADMIN_PASSWORD and COUNSEL_ADMIN_PASSWORD_CONFIRM values of at least 12 characters.');
}

$config = (require dirname(__DIR__).'/config.php')['database'];
if ($config['name'] !== 'counsel_php') {
    throw new RuntimeException('Administrator bootstrap is restricted to the counsel_php replacement database.');
}
$db = new PDO(
    'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['name'].';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

if ((int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND deleted_at IS NULL")->fetchColumn() > 0) {
    throw new RuntimeException('A super administrator already exists; no account was changed.');
}

$insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at)
    VALUES (?, ?, \'super_admin\', ?, 1, NOW(), NOW())');
$insert->execute([
    trim($argv[2]),
    trim($argv[1]),
    password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
]);
putenv('COUNSEL_ADMIN_PASSWORD');
putenv('COUNSEL_ADMIN_PASSWORD_CONFIRM');
unset($password, $confirmation);

echo "Initial super administrator created. Remove the temporary password environment variables.\n";
