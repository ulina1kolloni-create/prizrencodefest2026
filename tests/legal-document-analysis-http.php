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
$baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8195';
if (! in_array($baseUrl, ['http://127.0.0.1:8195'], true)) {
    throw new RuntimeException('Document HTTP tests require the Laragon Apache preview on port 8195.');
}

$clientEmail = 'document-http-'.bin2hex(random_bytes(12)).'@example.invalid';
$otherEmail = 'document-owner-'.bin2hex(random_bytes(12)).'@example.invalid';
$lawyerEmail = 'document-lawyer-'.bin2hex(random_bytes(12)).'@example.invalid';
$testIp = '127.0.0.14';
$rateKey = hash('sha256', 'auth:'.$testIp);
$existingRateLimit = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
$existingRateLimit->execute([$rateKey]);
if ((int) $existingRateLimit->fetchColumn() !== 0) {
    throw new RuntimeException('Document HTTP test IP already has a rate-limit record.');
}
$password = bin2hex(random_bytes(16));
$documentPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-document-http-'.bin2hex(random_bytes(8)).'.pdf';
$invalidPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-document-invalid-'.bin2hex(random_bytes(8)).'.pdf';
$otherAnalysisId = null;
$ownedAnalysisId = null;

function documentHttpCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function documentHttpRequest(CurlHandle $client, string $baseUrl, string $path, ?array $form = null): array
{
    curl_setopt_array($client, [
        CURLOPT_URL => $baseUrl.$path,
        CURLOPT_POST => $form !== null,
    ]);
    if ($form !== null) {
        curl_setopt($client, CURLOPT_POSTFIELDS, $form);
    }
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('Document HTTP request failed: '.curl_error($client));
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [
        curl_getinfo($client, CURLINFO_RESPONSE_CODE),
        substr($response, 0, $headerSize),
        substr($response, $headerSize),
    ];
}

function documentHttpCsrf(string $html): string
{
    documentHttpCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1,
        'The document analyzer form did not include a CSRF token.');

    return $match[1];
}

try {
    $insertUser = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at)
        VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
    $insertUser->execute(['Synthetic Document Client', $clientEmail, 'client', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $insertUser->execute(['Synthetic Other Client', $otherEmail, 'client', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $insertUser->execute(['Synthetic Document Lawyer', $lawyerEmail, 'lawyer', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $otherUserQuery = $db->prepare('SELECT id FROM users WHERE email = ? AND role = ?');
    $otherUserQuery->execute([$otherEmail, 'client']);
    $otherUserId = (int) $otherUserQuery->fetchColumn();
    $clientUserQuery = $db->prepare('SELECT id FROM users WHERE email = ? AND role = ?');
    $clientUserQuery->execute([$clientEmail, 'client']);
    $clientUserId = (int) $clientUserQuery->fetchColumn();
    $insertAnalysis = $db->prepare('INSERT INTO legal_document_analyses
        (user_id, specialization_id, source_filename, analysis, created_at, updated_at)
        VALUES (?, NULL, ?, ?, NOW(), NOW())');
    $insertAnalysis->execute([
        $otherUserId,
        'Synthetic private analysis.pdf',
        json_encode(['locale' => 'en', 'document_type' => 'Synthetic only'], JSON_THROW_ON_ERROR),
    ]);
    $otherAnalysisId = (int) $db->lastInsertId();
    $insertAnalysis->execute([
        $clientUserId,
        'Synthetic owned analysis.pdf',
        json_encode([
            'locale' => 'sq',
            'document_type' => 'Synthetic only',
            'summary' => 'Synthetic summary',
            'primary_specialization' => ['id' => null, 'name' => 'Synthetic area'],
            'translations' => [
                'en' => [
                    'locale' => 'en',
                    'document_type' => 'Synthetic only',
                    'summary' => 'Synthetic summary in English',
                    'primary_specialization' => ['id' => null, 'name' => 'Synthetic area'],
                ],
            ],
        ], JSON_THROW_ON_ERROR),
    ]);
    $ownedAnalysisId = (int) $db->lastInsertId();

    $client = curl_init();
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 15,
        CURLOPT_INTERFACE => $testIp,
    ]);
    [$loginStatus, , $loginPage] = documentHttpRequest($client, $baseUrl, '/login');
    documentHttpCheck($loginStatus === 200, 'Login page request returned HTTP '.$loginStatus.': '.substr(strip_tags($loginPage), 0, 120));
    $token = documentHttpCsrf($loginPage);
    [$status, , $loginBody] = documentHttpRequest($client, $baseUrl, '/login', [
        '_token' => $token,
        'email' => $clientEmail,
        'password' => $password,
        'role' => 'client',
    ]);
    documentHttpCheck($status === 303, 'Synthetic client could not log in for document tests: '.substr(strip_tags($loginBody), 0, 120));

    [$status, , $page] = documentHttpRequest($client, $baseUrl, '/document-analyzer');
    documentHttpCheck($status === 200 && str_contains($page, 'data-document-analyzer')
        && str_contains($page, 'Groq') && ! str_contains($page, 'Synthetic private analysis.pdf'),
        'Client document analyzer page did not render safely.');
    [$status, , $reportPage] = documentHttpRequest($client, $baseUrl, '/document-analyzer?analysis='.$ownedAnalysisId);
    documentHttpCheck($status === 200
        && preg_match('~<title>[^<]*Counsel</title>~', $reportPage) === 1
        && str_contains($reportPage, '>Shqip</option>')
        && ! str_contains($reportPage, 'ui.language_albanian'),
        'Rendering a saved analysis replaced the site translations with report translations.');
    $token = documentHttpCsrf($page);
    documentHttpCheck(file_put_contents($documentPath, "%PDF-1.4\nSynthetic test fixture only.\n%%EOF\n") !== false,
        'Could not create the synthetic PDF upload.');
    $testFile = new CURLFile($documentPath, 'application/pdf', 'synthetic-test.pdf');
    [$status] = documentHttpRequest($client, $baseUrl, '/document-analyzer', [
        '_token' => 'invalid',
        'document' => $testFile,
    ]);
    documentHttpCheck($status === 419, 'Document analyzer accepted an invalid CSRF token.');

    [$status, $headers] = documentHttpRequest($client, $baseUrl, '/document-analyzer', [
        '_token' => $token,
        'document' => new CURLFile($documentPath, 'application/pdf', 'synthetic-test.pdf'),
    ]);
    documentHttpCheck($status === 303 && preg_match('~^Location: /document-analyzer\r?$~mi', $headers) === 1,
        'Document analysis without consent was not rejected.');
    [, , $page] = documentHttpRequest($client, $baseUrl, '/document-analyzer');
    documentHttpCheck(str_contains($page, 'Confirm that you agree to send extracted document text to Groq')
        || str_contains($page, 'Konfirmoni se pranoni'),
        'The explicit Groq consent requirement was not shown.');

    documentHttpCheck(file_put_contents($invalidPath, 'Synthetic plain text, not a PDF.') !== false,
        'Could not create the invalid PDF fixture.');
    [$status] = documentHttpRequest($client, $baseUrl, '/document-analyzer', [
        '_token' => documentHttpCsrf($page),
        'consent' => '1',
        'document' => new CURLFile($invalidPath, 'application/pdf', 'misleading-file.pdf'),
    ]);
    documentHttpCheck($status === 303, 'A non-PDF file with a PDF extension was accepted.');
    [, , $page] = documentHttpRequest($client, $baseUrl, '/document-analyzer');
    documentHttpCheck(str_contains($page, 'Upload a valid PDF or DOCX')
        || str_contains($page, 'Ngarkoni dokument të vlefshëm PDF ose DOCX'),
        'An invalid document upload did not show a validation message.');

    [$status] = documentHttpRequest($client, $baseUrl, '/document-analyzer?analysis='.$otherAnalysisId);
    documentHttpCheck($status === 404, 'A client accessed another clients saved analysis.');
    [$status] = documentHttpRequest($client, $baseUrl, '/document-analyzer/'.$otherAnalysisId.'/delete', [
        '_token' => documentHttpCsrf($page),
        '_method' => 'DELETE',
    ]);
    documentHttpCheck($status === 404, 'A client deleted another client’s saved analysis.');
    $stillPresent = $db->prepare('SELECT COUNT(*) FROM legal_document_analyses WHERE id = ? AND user_id = ?');
    $stillPresent->execute([$otherAnalysisId, $otherUserId]);
    documentHttpCheck((int) $stillPresent->fetchColumn() === 1,
        'A foreign saved analysis was changed by another client.');
    curl_close($client);

    $lawyer = curl_init();
    curl_setopt_array($lawyer, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 15,
        CURLOPT_INTERFACE => $testIp,
    ]);
    [, , $loginPage] = documentHttpRequest($lawyer, $baseUrl, '/login');
    [$status, , $loginBody] = documentHttpRequest($lawyer, $baseUrl, '/login', [
        '_token' => documentHttpCsrf($loginPage),
        'email' => $lawyerEmail,
        'password' => $password,
        'role' => 'lawyer',
    ]);
    documentHttpCheck($status === 303, 'Synthetic lawyer could not log in for role checks: '.substr(strip_tags($loginBody), 0, 120));
    [$status] = documentHttpRequest($lawyer, $baseUrl, '/document-analyzer');
    documentHttpCheck($status === 403, 'A lawyer accessed the client document analyzer.');
    curl_close($lawyer);

    echo "Document analyzer Apache permission, CSRF, consent, validation, and ownership checks passed.\n";
} finally {
    $deleteUser = $db->prepare('DELETE FROM users WHERE email IN (?, ?, ?)');
    $deleteUser->execute([$clientEmail, $otherEmail, $lawyerEmail]);
    $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?')->execute([$rateKey]);
    $remainingRateLimit = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
    $remainingRateLimit->execute([$rateKey]);
    documentHttpCheck((int) $remainingRateLimit->fetchColumn() === 0,
        'Synthetic document HTTP rate-limit cleanup failed.');
    if (is_file($documentPath)) {
        unlink($documentPath);
    }
    if (is_file($invalidPath)) {
        unlink($invalidPath);
    }
}
