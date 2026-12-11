<?php

declare(strict_types=1);

$config = require dirname(__DIR__).'/config.php';
$database = $config['database'];
if ($database['host'] !== '127.0.0.1' || (string) $database['port'] !== '3306' || $database['name'] !== 'counsel_php') {
    throw new RuntimeException('Questionnaire HTTP tests require the isolated local counsel_php database.');
}
$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);
$baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8195';
if ($baseUrl !== 'http://127.0.0.1:8195') {
    throw new RuntimeException('Questionnaire HTTP tests require the Laragon Apache preview on port 8195.');
}

function questionnaireHttpCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function questionnaireHttpRequest(CurlHandle $client, string $baseUrl, string $path, ?array $form = null): array
{
    $options = [CURLOPT_URL => $baseUrl.$path];
    if ($form === null) {
        $options[CURLOPT_HTTPGET] = true;
    } else {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $form;
    }
    curl_setopt_array($client, $options);
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('Questionnaire HTTP request failed.');
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [
        'status' => (int) curl_getinfo($client, CURLINFO_RESPONSE_CODE),
        'headers' => substr($response, 0, $headerSize),
        'body' => substr($response, $headerSize),
    ];
}

function questionnaireCsrf(string $html): string
{
    questionnaireHttpCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1,
        'The questionnaire page did not include a CSRF token.');

    return $match[1];
}

$suffix = bin2hex(random_bytes(12));
$email = 'questionnaire-http-'.$suffix.'@example.invalid';
$testIp = '127.0.0.15';
$rateKey = hash('sha256', 'auth:'.$testIp);
$existingRateLimit = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
$existingRateLimit->execute([$rateKey]);
if ((int) $existingRateLimit->fetchColumn() !== 0) {
    throw new RuntimeException('Questionnaire HTTP test IP already has a rate-limit record.');
}
$password = bin2hex(random_bytes(16));
$clientId = null;
$client = null;

try {
    $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at)
        VALUES (?, ?, \'client\', ?, 1, NOW(), NOW())');
    $insert->execute([
        'Synthetic Questionnaire Client',
        $email,
        password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
    ]);
    $clientId = (int) $db->lastInsertId();

    $client = curl_init();
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_INTERFACE => $testIp,
    ]);
    $guestPage = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    questionnaireHttpCheck($guestPage['status'] === 302
        && preg_match('~^Location: /login\r?$~mi', $guestPage['headers']) === 1,
        'The questionnaire did not require authentication.');

    $loginPage = questionnaireHttpRequest($client, $baseUrl, '/login');
    questionnaireHttpCheck($loginPage['status'] === 200, 'The login page did not return HTTP 200.');
    $login = questionnaireHttpRequest($client, $baseUrl, '/login', [
        '_token' => questionnaireCsrf($loginPage['body']),
        'email' => $email,
        'password' => $password,
        'role' => 'client',
    ]);
    questionnaireHttpCheck($login['status'] === 303, 'The synthetic questionnaire client could not log in.');

    $page = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    questionnaireHttpCheck($page['status'] === 200
        && str_contains($page['body'], 'name="matters[]"')
        && str_contains($page['body'], 'value="Contract Law"'),
        'The authenticated questionnaire did not render database specializations.');
    $csrf = questionnaireCsrf($page['body']);
    $localeSwitch = questionnaireHttpRequest($client, $baseUrl, '/language', [
        '_token' => $csrf,
        'locale' => 'en',
        'return_to' => '/questionnaire',
    ]);
    questionnaireHttpCheck($localeSwitch['status'] === 303
        && preg_match('~^Location: /questionnaire\r?$~mi', $localeSwitch['headers']) === 1,
        'Changing language did not return to the questionnaire.');
    $page = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    $csrf = questionnaireCsrf($page['body']);
    $localeRestore = questionnaireHttpRequest($client, $baseUrl, '/language', [
        '_token' => $csrf,
        'locale' => 'sq',
        'return_to' => '/questionnaire',
    ]);
    questionnaireHttpCheck($localeRestore['status'] === 303
        && preg_match('~^Location: /questionnaire\r?$~mi', $localeRestore['headers']) === 1,
        'Restoring language did not return to the questionnaire.');
    $page = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    $csrf = questionnaireCsrf($page['body']);
    $invalid = questionnaireHttpRequest($client, $baseUrl, '/questionnaire', [
        '_token' => 'invalid',
        'legal_need' => 'contract dispute',
    ]);
    questionnaireHttpCheck($invalid['status'] === 419, 'The questionnaire accepted an invalid CSRF token.');

    $invalidFields = questionnaireHttpRequest($client, $baseUrl, '/questionnaire', [
        '_token' => $csrf,
        'legal_need' => str_repeat('x', 101),
        'urgency' => 'unsupported',
        'location' => 'Synthetic City',
    ]);
    questionnaireHttpCheck($invalidFields['status'] === 303, 'Invalid questionnaire fields were not rejected.');
    $page = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    questionnaireHttpCheck(str_contains($page['body'], 'role="alert"'),
        'Questionnaire validation errors were not displayed.');

    $submitted = questionnaireHttpRequest($client, $baseUrl, '/questionnaire', [
        '_token' => questionnaireCsrf($page['body']),
        'legal_need' => 'I need help with a contract dispute.',
        'urgency' => 'soon',
        'location' => 'Synthetic City',
        'matters[]' => 'Contract Law',
    ]);
    questionnaireHttpCheck($submitted['status'] === 303
        && preg_match('~^Location: /questionnaire\r?$~mi', $submitted['headers']) === 1,
        'The questionnaire did not save its session results.');
    $results = questionnaireHttpRequest($client, $baseUrl, '/questionnaire');
    questionnaireHttpCheck($results['status'] === 200
        && str_contains($results['body'], 'recommendation-box')
        && str_contains($results['body'], 'specialization=Contract'),
        'The questionnaire result page returned HTTP '.$results['status']
        .' with recommendation card '.(str_contains($results['body'], 'recommendation-box') ? 'present' : 'missing')
        .' and matching link '.(str_contains($results['body'], 'specialization=Contract') ? 'present' : 'missing').'.');
    $matchingLawyers = questionnaireHttpRequest($client, $baseUrl, '/lawyers?specialization=Contract+Law');
    questionnaireHttpCheck($matchingLawyers['status'] === 200,
        'The questionnaire recommendation link did not reach the lawyer directory.');

    echo "Questionnaire Apache authentication, CSRF, validation, session scoring, recommendations, and directory-link checks passed.\n";
} finally {
    if ($client instanceof CurlHandle) {
        curl_close($client);
    }
    if ($clientId !== null) {
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$clientId]);
    }
    $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?')->execute([$rateKey]);
    $remainingRateLimit = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
    $remainingRateLimit->execute([$rateKey]);
    questionnaireHttpCheck((int) $remainingRateLimit->fetchColumn() === 0,
        'Synthetic questionnaire rate-limit cleanup failed.');
}
