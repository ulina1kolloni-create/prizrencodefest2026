<?php

declare(strict_types=1);

$project = dirname(__DIR__);
$config = require $project.'/config.php';
$database = $config['database'];
if ($database['host'] !== '127.0.0.1' || (string) $database['port'] !== '3306' || $database['name'] !== 'counsel_php') {
    throw new RuntimeException('Contact HTTP tests require the isolated local counsel_php database.');
}

$mail = $config['mail'];
$mailConfigured = filter_var($mail['username'], FILTER_VALIDATE_EMAIL)
    && $mail['password'] !== ''
    && filter_var($mail['to'], FILTER_VALIDATE_EMAIL);
$baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8195';
if ($baseUrl !== 'http://127.0.0.1:8195') {
    throw new RuntimeException('Contact HTTP tests require the Laragon Apache preview on port 8195.');
}

$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

function contactHttpCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function contactHttpRequest(CurlHandle $client, string $baseUrl, ?array $form = null): array
{
    $options = [CURLOPT_URL => $baseUrl.'/contact'];
    if ($form === null) {
        $options[CURLOPT_HTTPGET] = true;
    } else {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($form);
    }
    curl_setopt_array($client, $options);
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('Contact HTTP request failed.');
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [
        'status' => (int) curl_getinfo($client, CURLINFO_RESPONSE_CODE),
        'headers' => substr($response, 0, $headerSize),
        'body' => substr($response, $headerSize),
    ];
}

function contactHttpCsrf(string $html): string
{
    contactHttpCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1,
        'Contact page did not render a CSRF token.');

    return $match[1];
}

$suffix = bin2hex(random_bytes(12));
$ip = '127.0.0.3';
$limiterKey = hash('sha256', 'contact:'.$ip);
$name = 'Synthetic Contact Test';
$email = 'contact-http-'.$suffix.'@example.invalid';
$subject = 'Synthetic contact '.$suffix;
$message = 'Synthetic contact message for the Apache integration test.';
$client = null;
$fixtureExists = false;

try {
    $existingLimit = $db->prepare('SELECT attempts FROM request_limits WHERE limiter_key = ?');
    $existingLimit->execute([$limiterKey]);
    contactHttpCheck($existingLimit->fetchColumn() === false,
        'The reserved synthetic contact rate-limit key already exists.');

    $existingMessage = $db->prepare('SELECT COUNT(*) FROM contact_messages WHERE email = ? AND subject = ?');
    $existingMessage->execute([$email, $subject]);
    contactHttpCheck((int) $existingMessage->fetchColumn() === 0, 'The unique synthetic contact fixture already exists.');

    $client = curl_init();
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_INTERFACE => $ip,
    ]);

    $page = contactHttpRequest($client, $baseUrl);
    contactHttpCheck($page['status'] === 200, 'Contact form returned HTTP '.$page['status'].'.');
    $token = contactHttpCsrf($page['body']);

    $invalidCsrf = contactHttpRequest($client, $baseUrl, [
        '_token' => 'invalid',
        'name' => $name,
        'email' => $email,
        'subject' => $subject,
        'message' => $message,
    ]);
    contactHttpCheck($invalidCsrf['status'] === 419, 'Invalid contact CSRF token was not rejected.');

    $invalidForm = contactHttpRequest($client, $baseUrl, [
        '_token' => $token,
        'name' => $name,
        'email' => 'not-an-email',
        'subject' => $subject,
        'message' => $message,
    ]);
    contactHttpCheck($invalidForm['status'] === 303
        && preg_match('~^Location: /contact\r?$~mi', $invalidForm['headers']) === 1,
        'Invalid contact form did not redirect to the form.');

    $page = contactHttpRequest($client, $baseUrl);
    contactHttpCheck($page['status'] === 200 && str_contains($page['body'], 'class="field-error"'),
        'Invalid contact email did not produce a visible validation error.');
    $token = contactHttpCsrf($page['body']);

    if (! $mailConfigured) {
        $validForm = contactHttpRequest($client, $baseUrl, [
            '_token' => $token,
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
        ]);
        contactHttpCheck($validForm['status'] === 303
            && preg_match('~^Location: /contact\r?$~mi', $validForm['headers']) === 1,
            'Valid contact form did not redirect after saving.');

        $saved = $db->prepare('SELECT id, status FROM contact_messages
            WHERE name = ? AND email = ? AND subject = ? AND message = ?');
        $saved->execute([$name, $email, $subject, $message]);
        $row = $saved->fetch(PDO::FETCH_ASSOC);
        contactHttpCheck(is_array($row) && $row['status'] === 'new',
            'Valid synthetic contact message was not persisted.');
        $fixtureExists = true;

        $page = contactHttpRequest($client, $baseUrl);
        $translations = require $project.'/lang/sq/app.php';
        $expectedNotice = $translations['contact']['email_not_configured'];
        contactHttpCheck($page['status'] === 200 && str_contains($page['body'], $expectedNotice),
            'The contact form did not disclose that SMTP delivery is unconfigured.');
    } else {
        echo "SMTP is configured; valid contact submission was skipped to prevent sending a test email.\n";
    }

    echo "Contact HTTP CSRF and validation checks passed.";
    if (! $mailConfigured) {
        echo " Synthetic persistence and unconfigured-SMTP response passed.";
    }
    echo "\n";
} finally {
    if ($client instanceof CurlHandle) {
        curl_close($client);
    }
    if ($fixtureExists) {
        $delete = $db->prepare('DELETE FROM contact_messages
            WHERE name = ? AND email = ? AND subject = ? AND message = ? AND status = \'new\'');
        $delete->execute([$name, $email, $subject, $message]);
        contactHttpCheck($delete->rowCount() === 1, 'Exact synthetic contact fixture cleanup failed.');
    }
    $deleteLimit = $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?');
    $deleteLimit->execute([$limiterKey]);
    contactHttpCheck($deleteLimit->rowCount() <= 1, 'Synthetic contact rate-limit cleanup failed.');
}
