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
    CURLOPT_INTERFACE => '127.0.0.13',
]);

function lawyerCredentialCheck(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function lawyerCredentialRequest(CurlHandle $client, string $path, ?array $form = null): array
{
    $baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8194';
    if (! in_array($baseUrl, ['http://127.0.0.1:8194', 'http://127.0.0.1:8195'], true)) {
        throw new RuntimeException('HTTP tests require a supported local preview URL.');
    }
    curl_setopt($client, CURLOPT_URL, $baseUrl.$path);
    curl_setopt($client, CURLOPT_POST, $form !== null);
    if ($form !== null) {
        $multipart = count(array_filter($form, static fn (mixed $value): bool => $value instanceof CURLFile)) > 0;
        curl_setopt($client, CURLOPT_POSTFIELDS, $multipart ? $form : http_build_query($form));
    }
    $response = curl_exec($client);
    if (! is_string($response)) {
        throw new RuntimeException('HTTP request failed: '.curl_error($client));
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), substr($response, 0, $headerSize), substr($response, $headerSize)];
}

function lawyerCredentialCsrf(string $html): string
{
    lawyerCredentialCheck(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1,
        'Lawyer profile form did not include a CSRF token.');

    return $match[1];
}

$suffix = bin2hex(random_bytes(12));
$email = 'lawyer-credential-'.$suffix.'@example.invalid';
$password = 'Synthetic-Credential-Password-8195!';
$sourceIp = '127.0.0.13';
$rateKey = hash('sha256', 'auth:'.$sourceIp);
$temporaryFiles = [];
$userId = null;
$lawyerId = null;
$storedFile = null;

try {
    $insertUser = $db->prepare('INSERT INTO users
        (name, email, role, password, is_active, created_at, updated_at)
        VALUES (?, ?, \'lawyer\', ?, 1, NOW(), NOW())');
    $insertUser->execute([
        'Synthetic Credential Lawyer',
        $email,
        password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
    ]);
    $userId = (int) $db->lastInsertId();

    [$status, , $loginPage] = lawyerCredentialRequest($client, '/login/lawyer');
    lawyerCredentialCheck($status === 200, 'Lawyer login form was unavailable.');
    [$status, $headers] = lawyerCredentialRequest($client, '/login', [
        '_token' => lawyerCredentialCsrf($loginPage),
        'email' => $email,
        'password' => $password,
        'role' => 'lawyer',
    ]);
    lawyerCredentialCheck($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1,
        'Synthetic lawyer could not authenticate.');

    [$status, , $profileForm] = lawyerCredentialRequest($client, '/lawyer/profile/edit');
    lawyerCredentialCheck($status === 200 && str_contains($profileForm, 'name="credential"'),
        'Lawyer profile credential field was unavailable.');
    $profile = [
        '_token' => lawyerCredentialCsrf($profileForm),
        '_method' => 'PUT',
        'name' => 'Synthetic Credential Lawyer',
        'title' => 'Synthetic Counsel',
        'specialization' => '',
        'city' => 'Synthetic City',
        'years_experience' => '2',
        'languages' => 'English, Albanian',
        'consultation_fee' => '100',
        'summary' => 'Synthetic profile summary for credential upload coverage.',
        'biography' => 'Synthetic biography with sufficient length for the profile validation workflow.',
    ];
    $specialization = $db->query('SELECT name FROM specializations ORDER BY name LIMIT 1')->fetchColumn();
    lawyerCredentialCheck(is_string($specialization), 'No specialization is configured for the credential upload test.');
    $profile['specialization'] = $specialization;
    [$status] = lawyerCredentialRequest($client, '/lawyer/profile', array_merge($profile, ['_token' => 'invalid']));
    lawyerCredentialCheck($status === 419, 'Lawyer credential profile action accepted an invalid CSRF token.');

    $invalidPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-invalid-credential-'.bin2hex(random_bytes(8)).'.pdf';
    $temporaryFiles[] = $invalidPath;
    lawyerCredentialCheck(file_put_contents($invalidPath, 'not a PDF') === 9, 'Could not create the invalid upload fixture.');
    [$status] = lawyerCredentialRequest($client, '/lawyer/profile', $profile + [
        'credential' => new CURLFile($invalidPath, 'application/pdf', 'invalid credential.pdf'),
    ]);
    lawyerCredentialCheck($status === 303, 'Invalid lawyer credential upload was not returned to the form.');
    [$status, , $profileForm] = lawyerCredentialRequest($client, '/lawyer/profile/edit');
    lawyerCredentialCheck($status === 200 && str_contains($profileForm, 'field-error'),
        'Invalid lawyer credential upload did not show a validation error.');
    $lawyerQuery = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL');
    $lawyerQuery->execute([$userId]);
    lawyerCredentialCheck($lawyerQuery->fetchColumn() === false, 'Invalid credential upload created a lawyer profile.');

    $validPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-valid-credential-'.bin2hex(random_bytes(8)).'.pdf';
    $temporaryFiles[] = $validPath;
    $pdfBytes = "%PDF-1.4\nsynthetic test document\n%%EOF\n";
    lawyerCredentialCheck(file_put_contents($validPath, $pdfBytes) === strlen($pdfBytes),
        'Could not create the valid upload fixture.');
    $profile['_token'] = lawyerCredentialCsrf($profileForm);
    $profile['credential'] = new CURLFile($validPath, 'application/pdf', 'Synthetic lawyer credential.pdf');
    [$status, $headers] = lawyerCredentialRequest($client, '/lawyer/profile', $profile);
    lawyerCredentialCheck($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1,
        'Valid lawyer credential upload did not save the profile.');

    $lawyerQuery->execute([$userId]);
    $lawyerId = $lawyerQuery->fetchColumn();
    lawyerCredentialCheck($lawyerId !== false, 'Valid profile submission did not create its lawyer profile.');
    $documentQuery = $db->prepare('SELECT id, file_path, original_name FROM lawyer_documents
        WHERE lawyer_id = ? AND uploaded_by = ? AND original_name = ? ORDER BY id DESC LIMIT 1');
    $documentQuery->execute([$lawyerId, $userId, 'Synthetic lawyer credential.pdf']);
    $document = $documentQuery->fetch(PDO::FETCH_ASSOC);
    lawyerCredentialCheck($document !== false
        && preg_match('~\Alawyer-credentials/[a-f0-9]{32}\.pdf\z~', (string) $document['file_path']) === 1,
        'Valid lawyer credential metadata was not persisted safely.');
    $storedFile = dirname(__DIR__, 2).'/storage/private/'.str_replace('/', DIRECTORY_SEPARATOR, $document['file_path']);
    lawyerCredentialCheck(is_file($storedFile) && file_get_contents($storedFile) === $pdfBytes,
        'Valid lawyer credential bytes were not persisted in private storage.');
    [$status, , $savedProfile] = lawyerCredentialRequest($client, '/lawyer/profile/edit');
    lawyerCredentialCheck($status === 200 && str_contains($savedProfile, 'Synthetic lawyer credential.pdf'),
        'Lawyer could not read the uploaded credential from profile settings.');

    echo "PASS: invalid CSRF and upload validation were rejected; valid lawyer credential metadata and private bytes persisted.".PHP_EOL;
} finally {
    if ($userId !== null) {
        $profiles = $db->prepare('SELECT id FROM lawyers WHERE user_id = ?');
        $profiles->execute([$userId]);
        foreach ($profiles->fetchAll(PDO::FETCH_COLUMN) as $profileId) {
            $documents = $db->prepare('SELECT id, file_path FROM lawyer_documents WHERE lawyer_id = ? AND uploaded_by = ?');
            $documents->execute([$profileId, $userId]);
            foreach ($documents->fetchAll(PDO::FETCH_ASSOC) as $documentRow) {
                if (preg_match('~\Alawyer-credentials/[a-f0-9]{32}\.(?:pdf|jpg|png)\z~', (string) $documentRow['file_path']) !== 1) {
                    throw new RuntimeException('Unexpected synthetic credential path during cleanup.');
                }
                $path = dirname(__DIR__, 2).'/storage/private/'.str_replace('/', DIRECTORY_SEPARATOR, $documentRow['file_path']);
                if (is_file($path) && ! unlink($path)) {
                    throw new RuntimeException('Could not remove the synthetic private credential.');
                }
                $db->prepare('DELETE FROM lawyer_documents WHERE id = ? AND lawyer_id = ? AND uploaded_by = ?')
                    ->execute([(int) $documentRow['id'], (int) $profileId, $userId]);
            }
            $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?')
                ->execute(['App\\Models\\Lawyer', (int) $profileId]);
            $db->prepare('DELETE FROM lawyers WHERE id = ? AND user_id = ?')->execute([(int) $profileId, $userId]);
        }
    }
    $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?')->execute([$rateKey]);
    if ($userId !== null) {
        $db->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$userId, $email]);
    }
    foreach ($temporaryFiles as $temporaryFile) {
        if (is_file($temporaryFile) && ! unlink($temporaryFile)) {
            throw new RuntimeException('Could not remove a temporary credential upload fixture.');
        }
    }
    $remainingUser = $db->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $remainingUser->execute([$email]);
    lawyerCredentialCheck((int) $remainingUser->fetchColumn() === 0, 'Synthetic lawyer account cleanup failed.');
    $remainingProfiles = $db->prepare('SELECT COUNT(*) FROM lawyers WHERE user_id = ?');
    $remainingProfiles->execute([$userId]);
    lawyerCredentialCheck((int) $remainingProfiles->fetchColumn() === 0, 'Synthetic lawyer profile cleanup failed.');
    $remainingDocuments = $db->prepare('SELECT COUNT(*) FROM lawyer_documents WHERE uploaded_by = ? AND original_name = ?');
    $remainingDocuments->execute([$userId, 'Synthetic lawyer credential.pdf']);
    lawyerCredentialCheck((int) $remainingDocuments->fetchColumn() === 0, 'Synthetic lawyer credential cleanup failed.');
    $remainingLimits = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
    $remainingLimits->execute([$rateKey]);
    lawyerCredentialCheck((int) $remainingLimits->fetchColumn() === 0, 'Synthetic authentication rate-limit cleanup failed.');
    if ($storedFile !== null && is_file($storedFile)) {
        throw new RuntimeException('Synthetic credential cleanup left a private file behind.');
    }
    curl_close($client);
}
