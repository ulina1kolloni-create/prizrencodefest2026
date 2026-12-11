<?php

declare(strict_types=1);

$config = (require dirname(__DIR__).'/config.php')['database'];
if ($config['host'] !== '127.0.0.1' || (string) $config['port'] !== '3306' || $config['name'] !== 'counsel_php') {
    throw new RuntimeException('HTTP tests require the isolated local counsel_php database.');
}
$db = new PDO(
    'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['name'].';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

function crudGuardCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function crudGuardRequest(CurlHandle $client, string $path, ?array $form = null): array
{
    $baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8194';
    if (! in_array($baseUrl, ['http://127.0.0.1:8194', 'http://127.0.0.1:8195'], true)) {
        throw new RuntimeException('HTTP tests require a supported local preview URL.');
    }
    curl_setopt($client, CURLOPT_URL, $baseUrl.$path);
    curl_setopt($client, CURLOPT_POST, $form !== null);
    if ($form !== null) {
        curl_setopt($client, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('HTTP request failed: '.curl_error($client));
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), substr($response, 0, $headerSize), substr($response, $headerSize)];
}

function crudGuardClient(string $sourceAddress): CurlHandle
{
    $client = curl_init();
    if (! $client instanceof CurlHandle) {
        throw new RuntimeException('Unable to create an HTTP test session.');
    }
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_INTERFACE => $sourceAddress,
    ]);

    return $client;
}

function crudGuardCsrf(string $html): string
{
    crudGuardCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1, 'CSRF token missing.');

    return $match[1];
}

function crudGuardLogin(CurlHandle $client, string $email, string $password, string $landingPath = '/admin'): string
{
    [$status, , $form] = crudGuardRequest($client, '/admin/sign-in');
    crudGuardCheck($status === 200, 'Synthetic administrator sign-in form was unavailable.');
    [$status, $headers] = crudGuardRequest($client, '/login', [
        '_token' => crudGuardCsrf($form),
        'email' => $email,
        'password' => $password,
        'role' => 'administrator',
    ]);
    crudGuardCheck($status === 303 && preg_match('~^Location: /admin\r?$~mi', $headers) === 1,
        'Synthetic administrator could not authenticate.');
    [$status, , $page] = crudGuardRequest($client, $landingPath);
    crudGuardCheck($status === 200, 'Synthetic administrator page was unavailable: '.$landingPath);

    return crudGuardCsrf($page);
}

$suffix = bin2hex(random_bytes(12));
$superEmail = 'crud-guard-super-'.$suffix.'@example.invalid';
$restrictedEmail = 'crud-guard-lawyers-'.$suffix.'@example.invalid';
$superPassword = 'Synthetic-Super-Password-8195!';
$restrictedPassword = 'Synthetic-Restricted-Password-8195!';
$superClient = crudGuardClient('127.0.0.10');
$restrictedClient = crudGuardClient('127.0.0.11');
$userEmails = [$superEmail, $restrictedEmail];
$rateKeys = [
    hash('sha256', 'auth:127.0.0.10'),
    hash('sha256', 'auth:127.0.0.11'),
];

try {
    $insertUser = $db->prepare('INSERT INTO users
        (name, email, role, password, is_active, admin_permissions, created_at, updated_at)
        VALUES (?, ?, ?, ?, 1, ?, NOW(), NOW())');
    $insertUser->execute([
        'Synthetic CRUD Guard Super Admin',
        $superEmail,
        'super_admin',
        password_hash($superPassword, PASSWORD_BCRYPT, ['cost' => 12]),
        null,
    ]);
    $insertUser->execute([
        'Synthetic CRUD Guard Restricted Admin',
        $restrictedEmail,
        'admin',
        password_hash($restrictedPassword, PASSWORD_BCRYPT, ['cost' => 12]),
        json_encode(['lawyers'], JSON_THROW_ON_ERROR),
    ]);

    $superCsrf = crudGuardLogin($superClient, $superEmail, $superPassword);
    $csrfCases = [
        ['/admin/clients', []],
        ['/admin/clients/999999999', ['_method' => 'PUT']],
        ['/admin/clients/999999999', ['_method' => 'DELETE']],
        ['/admin/appointments/999999999', ['_method' => 'PATCH']],
        ['/admin/appointments/999999999', ['_method' => 'DELETE']],
        ['/admin/lawyers', []],
        ['/admin/lawyers/999999999', ['_method' => 'PUT']],
        ['/admin/lawyers/999999999', ['_method' => 'DELETE']],
        ['/admin/specializations', []],
        ['/admin/specializations/999999999', ['_method' => 'PUT']],
        ['/admin/specializations/999999999', ['_method' => 'DELETE']],
        ['/admin/administrators', []],
        ['/admin/administrators/999999999', ['_method' => 'PUT']],
        ['/admin/administrators/999999999/status', ['_method' => 'PATCH']],
        ['/admin/reviews/999999999', ['_method' => 'PATCH']],
        ['/admin/reviews/999999999', ['_method' => 'DELETE']],
        ['/admin/contact-messages/999999999', ['_method' => 'PATCH']],
        ['/admin/contact-messages/999999999', ['_method' => 'DELETE']],
        ['/admin/lawyers/999999999/verification', ['_method' => 'PATCH']],
        ['/admin/lawyers/999999999/credentials', []],
        ['/admin/notifications/999999999/read', []],
        ['/admin/notifications/read-all', []],
    ];
    foreach ($csrfCases as [$path, $fields]) {
        [$status] = crudGuardRequest($superClient, $path, ['_token' => 'invalid'] + $fields);
        crudGuardCheck($status === 419, 'Invalid CSRF token was accepted by '.$path.' '.json_encode($fields).'.');
    }

    $restrictedCsrf = crudGuardLogin($restrictedClient, $restrictedEmail, $restrictedPassword, '/admin/lawyers');
    $permissionCases = [
        ['/admin/clients', []],
        ['/admin/appointments/999999999', ['_method' => 'PATCH']],
        ['/admin/lawyers/999999999/verification', ['_method' => 'PATCH']],
        ['/admin/lawyers/999999999/credentials', []],
        ['/admin/reviews/999999999', ['_method' => 'PATCH']],
        ['/admin/contact-messages/999999999', ['_method' => 'PATCH']],
        ['/admin/specializations', []],
        ['/admin/administrators', []],
    ];
    foreach ($permissionCases as [$path, $fields]) {
        [$status] = crudGuardRequest($restrictedClient, $path, ['_token' => $restrictedCsrf] + $fields);
        crudGuardCheck($status === 403, 'Restricted administrator was not denied '.$path.' '.json_encode($fields).'.');
    }

    echo 'PASS: '.count($csrfCases).' admin mutation CSRF checks and '.count($permissionCases)
        .' direct least-privilege checks passed without modifying application records.'.PHP_EOL;
} finally {
    $deleteLimits = $db->prepare('DELETE FROM request_limits WHERE limiter_key IN (?, ?)');
    $deleteLimits->execute($rateKeys);
    $deleteUsers = $db->prepare('DELETE FROM users WHERE email IN (?, ?)');
    $deleteUsers->execute($userEmails);
    $remainingUsers = $db->prepare('SELECT COUNT(*) FROM users WHERE email IN (?, ?)');
    $remainingUsers->execute($userEmails);
    crudGuardCheck((int) $remainingUsers->fetchColumn() === 0, 'Synthetic administrator account cleanup failed.');
    $remainingLimits = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key IN (?, ?)');
    $remainingLimits->execute($rateKeys);
    crudGuardCheck((int) $remainingLimits->fetchColumn() === 0, 'Synthetic authentication rate-limit cleanup failed.');
    curl_close($superClient);
    curl_close($restrictedClient);
}
