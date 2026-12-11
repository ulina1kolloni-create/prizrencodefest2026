<?php

declare(strict_types=1);

$project = dirname(__DIR__);
$config = require $project.'/config.php';
$database = $config['database'];
if ($database['host'] !== '127.0.0.1' || (string) $database['port'] !== '3306' || $database['name'] !== 'counsel_php') {
    throw new RuntimeException('Live document tests require the isolated local counsel_php database.');
}
if (! is_string($config['chatbot']['groq_api_key'] ?? null) || trim($config['chatbot']['groq_api_key']) === '') {
    throw new RuntimeException('Live document tests require a server-side Groq API key.');
}

$baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8195';
if ($baseUrl !== 'http://127.0.0.1:8195') {
    throw new RuntimeException('Live document tests require the Laragon Apache preview on port 8195.');
}

$db = new PDO(
    'mysql:host='.$database['host'].';port='.$database['port'].';dbname='.$database['name'].';charset=utf8mb4',
    $database['username'],
    $database['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

function liveDocumentCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function liveDocumentPdf(): string
{
    $text = 'Synthetic contract only. Parties: Ada Example and Beta Example. Date: 2026-01-15. Duration: 12 months. Governing law, signatures, and payment details are intentionally omitted.';
    $escaped = strtr($text, ['\\' => '\\\\', '(' => '\(', ')' => '\)']);
    $stream = 'BT /F1 12 Tf 72 720 Td ('.$escaped.') Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF\n";
}

function liveDocumentRequest(CurlHandle $client, string $baseUrl, string $path, ?array $form = null): array
{
    $options = [
        CURLOPT_URL => $baseUrl.$path,
    ];
    if ($form !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $form;
    } else {
        $options[CURLOPT_HTTPGET] = true;
    }
    curl_setopt_array($client, $options);
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('The Apache document test request failed.');
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [
        'status' => (int) curl_getinfo($client, CURLINFO_RESPONSE_CODE),
        'headers' => substr($response, 0, $headerSize),
        'body' => substr($response, $headerSize),
    ];
}

function liveDocumentCsrf(string $html): string
{
    liveDocumentCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1,
        'A CSRF token was not rendered for the live document workflow.');

    return $match[1];
}

$suffix = bin2hex(random_bytes(10));
$email = 'live-document-'.$suffix.'@example.invalid';
$password = bin2hex(random_bytes(16));
$documentPath = tempnam(sys_get_temp_dir(), 'counsel-live-document-');
$userId = null;
$analysisId = null;
$client = null;

try {
    liveDocumentCheck(is_string($documentPath), 'Could not create the synthetic PDF fixture.');
    $pdf = liveDocumentPdf();
    liveDocumentCheck(strlen($pdf) <= 1024 * 1024 && str_starts_with($pdf, '%PDF-1.4'),
        'The synthetic PDF failed local size or signature validation.');
    liveDocumentCheck(file_put_contents($documentPath, $pdf) === strlen($pdf),
        'Could not write the synthetic PDF fixture.');
    unset($pdf);

    $insertUser = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at)
        VALUES (?, ?, \'client\', ?, 1, NOW(), NOW())');
    $insertUser->execute([
        'Synthetic Live Document Client',
        $email,
        password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
    ]);
    $userId = (int) $db->lastInsertId();

    $client = curl_init();
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 180,
    ]);

    $loginPage = liveDocumentRequest($client, $baseUrl, '/login');
    liveDocumentCheck($loginPage['status'] === 200,
        'The Apache login page returned HTTP '.$loginPage['status'].'.');
    $login = liveDocumentRequest($client, $baseUrl, '/login', [
        '_token' => liveDocumentCsrf($loginPage['body']),
        'email' => $email,
        'password' => $password,
        'role' => 'client',
    ]);
    liveDocumentCheck($login['status'] === 303, 'The synthetic client could not log in through Apache.');

    $analyzerPage = liveDocumentRequest($client, $baseUrl, '/document-analyzer');
    liveDocumentCheck($analyzerPage['status'] === 200, 'The authenticated document analyzer did not return HTTP 200.');
    $upload = liveDocumentRequest($client, $baseUrl, '/document-analyzer', [
        '_token' => liveDocumentCsrf($analyzerPage['body']),
        'consent' => '1',
        'document' => new CURLFile($documentPath, 'application/pdf', 'synthetic-live-contract.pdf'),
    ]);
    $uploadLocation = preg_match('~^Location: ([^\r\n]+)~mi', $upload['headers'], $locationMatch) === 1
        ? $locationMatch[1]
        : 'none';
    if ($upload['status'] !== 303
        || preg_match('~^Location: /document-analyzer\?analysis=([1-9][0-9]*)\r?$~mi', $upload['headers'], $match) !== 1) {
        $failurePage = $upload['status'] === 303 && $uploadLocation === '/document-analyzer'
            ? liveDocumentRequest($client, $baseUrl, '/document-analyzer')
            : null;
        $failureText = is_array($failurePage)
            ? html_entity_decode(strip_tags($failurePage['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : '';
        $capacityError = str_contains($failureText, 'temporarily at capacity or out of quota')
            || str_contains($failureText, 'përkohësisht i zënë ose pa kuotë');
        $unavailableError = str_contains($failureText, 'temporarily unavailable')
            || str_contains($failureText, 'përkohësisht nuk është i disponueshëm');
        $savedCount = $db->prepare('SELECT COUNT(*) FROM legal_document_analyses WHERE user_id = ?');
        $savedCount->execute([$userId]);
        liveDocumentCheck((int) $savedCount->fetchColumn() === 0,
            'The failed live upload unexpectedly left an analysis record.');
        $reason = $capacityError
            ? 'Groq reported capacity/quota unavailability'
            : ($unavailableError ? 'Groq reported temporary service unavailability' : 'the application reported an upload failure');
        throw new RuntimeException('Live PDF workflow stopped because '.$reason.'; no analysis was saved.');
    }
    $analysisId = (int) $match[1];

    $select = $db->prepare('SELECT source_filename, analysis FROM legal_document_analyses WHERE id = ? AND user_id = ?');
    $select->execute([$analysisId, $userId]);
    $stored = $select->fetch(PDO::FETCH_ASSOC);
    liveDocumentCheck(is_array($stored) && $stored['source_filename'] === 'synthetic-live-contract.pdf',
        'The live PDF analysis was not saved to the synthetic client account.');
    $report = json_decode((string) $stored['analysis'], true);
    liveDocumentCheck(is_array($report)
        && is_string($report['summary'] ?? null) && trim($report['summary']) !== ''
        && is_array($report['primary_specialization'] ?? null)
        && isset($report['primary_specialization']['id'], $report['primary_specialization']['name']),
        'Groq did not produce the required saved report fields.');
    $serializedReport = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    liveDocumentCheck(str_contains($serializedReport, 'Ada Example')
        && preg_match('/2026[- ]01[- ]15|January 15, 2026|15 January 2026/i', $serializedReport) === 1,
        'The live report did not retain the synthetic source facts.');
    echo "PASS: synthetic PDF uploaded, analyzed by live Groq, and saved in MySQL.\n";

    $display = liveDocumentRequest($client, $baseUrl, '/document-analyzer?analysis='.$analysisId);
    $displayText = html_entity_decode(strip_tags($display['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    liveDocumentCheck($display['status'] === 200
        && str_contains($display['body'], 'document-report')
        && str_contains($displayText, $report['summary']),
        'The saved live report did not render through Apache.');
    echo "PASS: saved live report displayed through Apache.\n";

    $translationLocale = ($report['locale'] ?? null) === 'sq' ? 'en' : 'sq';
    $translate = liveDocumentRequest($client, $baseUrl, '/document-analyzer/'.$analysisId.'/translate', [
        '_token' => liveDocumentCsrf($display['body']),
        'locale' => $translationLocale,
    ]);
    liveDocumentCheck($translate['status'] === 303,
        'The live Groq report translation did not complete through Apache.');
    $select->execute([$analysisId, $userId]);
    $translatedStored = $select->fetch(PDO::FETCH_ASSOC);
    $translatedReport = is_array($translatedStored) ? json_decode((string) $translatedStored['analysis'], true) : null;
    liveDocumentCheck(is_array($translatedReport)
        && ($translatedReport['translations'][$translationLocale]['locale'] ?? null) === $translationLocale
        && is_string($translatedReport['translations'][$translationLocale]['summary'] ?? null)
        && trim($translatedReport['translations'][$translationLocale]['summary']) !== '',
        'The live translated report was not persisted in MySQL.');
    $translatedDisplay = liveDocumentRequest(
        $client,
        $baseUrl,
        '/document-analyzer?analysis='.$analysisId.'&report_locale='.$translationLocale,
    );
    $translatedText = html_entity_decode(strip_tags($translatedDisplay['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    liveDocumentCheck($translatedDisplay['status'] === 200
        && str_contains($translatedText, $translatedReport['translations'][$translationLocale]['summary']),
        'The saved live translation did not render through Apache.');
    echo "PASS: live translation persisted and displayed.\n";

    $delete = liveDocumentRequest($client, $baseUrl, '/document-analyzer/'.$analysisId.'/delete', [
        '_token' => liveDocumentCsrf($translatedDisplay['body']),
        '_method' => 'DELETE',
    ]);
    liveDocumentCheck($delete['status'] === 303, 'The synthetic live analysis could not be deleted through Apache.');
    $verifyDeleted = $db->prepare('SELECT COUNT(*) FROM legal_document_analyses WHERE id = ? AND user_id = ?');
    $verifyDeleted->execute([$analysisId, $userId]);
    liveDocumentCheck((int) $verifyDeleted->fetchColumn() === 0,
        'The deleted synthetic analysis remains in MySQL.');
    $analysisId = null;
    echo "PASS: live analysis deleted and database state verified.\n";
} catch (GroqAiException $exception) {
    $httpStatus = $exception->httpStatus === null ? '' : ' HTTP '.$exception->httpStatus;
    $providerStatus = $exception->providerStatus === null ? '' : ' '.$exception->providerStatus;
    throw new RuntimeException('Live Groq document test failed: '.$exception->reason.$httpStatus.$providerStatus.'.', 0, $exception);
} finally {
    if ($client instanceof CurlHandle) {
        curl_close($client);
    }
    if ($userId !== null) {
        $db->prepare('DELETE FROM legal_document_analyses WHERE user_id = ?')->execute([$userId]);
        $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?')
            ->execute([hash('sha256', 'document-analysis:'.$userId)]);
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    }
    if (is_string($documentPath) && is_file($documentPath)) {
        unlink($documentPath);
    }
}
