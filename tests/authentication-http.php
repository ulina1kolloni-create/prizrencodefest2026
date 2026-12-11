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
curl_setopt_array($client, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_COOKIEFILE => '',
    CURLOPT_TIMEOUT => 10,
    CURLOPT_INTERFACE => '127.0.0.2',
]);

$rate = $db->prepare('SELECT attempts, window_start FROM request_limits WHERE limiter_key = ?');
$rate->execute([hash('sha256', 'auth:127.0.0.2')]);
$previousLimit = $rate->fetch(PDO::FETCH_ASSOC);
if ($previousLimit !== false && (int) $previousLimit['window_start'] + 60 > time()) {
    sleep((int) $previousLimit['window_start'] + 60 - time());
}

function request(CurlHandle $client, string $path, ?array $form = null): array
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

function newHttpClient(string $interface): CurlHandle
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
        CURLOPT_INTERFACE => $interface,
    ]);

    return $client;
}

function replayRememberCookie(string $rememberCookie, string $path): array
{
    $replay = curl_init();
    curl_setopt_array($replay, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_COOKIE => 'counsel_php_remember='.$rememberCookie,
    ]);

    try {
        return request($replay, $path);
    } finally {
        curl_close($replay);
    }
}

function requestJson(CurlHandle $client, string $path, array $payload, string $token, string $method = 'POST'): array
{
    if (! in_array($method, ['POST', 'PATCH'], true)) {
        throw new InvalidArgumentException('Unsupported JSON test method.');
    }
    $baseUrl = getenv('COUNSEL_TEST_BASE_URL') ?: 'http://127.0.0.1:8194';
    if (! in_array($baseUrl, ['http://127.0.0.1:8194', 'http://127.0.0.1:8195'], true)) {
        throw new RuntimeException('HTTP tests require a supported local preview URL.');
    }
    curl_setopt_array($client, [
        CURLOPT_URL => $baseUrl.$path,
        CURLOPT_POST => $method === 'POST',
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-TOKEN: '.$token],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
    if ($method === 'PATCH') {
        curl_setopt($client, CURLOPT_CUSTOMREQUEST, 'PATCH');
    } else {
        curl_setopt($client, CURLOPT_CUSTOMREQUEST, null);
    }
    $response = curl_exec($client);
    curl_setopt($client, CURLOPT_CUSTOMREQUEST, null);
    curl_setopt($client, CURLOPT_HTTPHEADER, []);
    curl_setopt($client, CURLOPT_POSTFIELDS, null);
    if (! is_string($response)) {
        throw new RuntimeException('JSON HTTP request failed: '.curl_error($client));
    }
    $headerSize = curl_getinfo($client, CURLINFO_HEADER_SIZE);

    return [curl_getinfo($client, CURLINFO_RESPONSE_CODE), substr($response, 0, $headerSize), substr($response, $headerSize)];
}

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function csrf(string $html): string
{
    check(preg_match('/name="_token" value="([a-f0-9]{64})"/', $html, $match) === 1, 'CSRF token missing.');

    return $match[1];
}

$email = 'http-test-'.bin2hex(random_bytes(12)).'@example.invalid';
$lawyerEmail = 'http-lawyer-'.bin2hex(random_bytes(12)).'@example.invalid';
$adminEmail = 'http-admin-'.bin2hex(random_bytes(12)).'@example.invalid';
$moderatorEmail = 'http-moderator-'.bin2hex(random_bytes(12)).'@example.invalid';
$otherEmail = 'http-other-'.bin2hex(random_bytes(12)).'@example.invalid';
$foreignClientEmail = 'http-foreign-client-'.bin2hex(random_bytes(12)).'@example.invalid';
$restrictedAdminEmail = null;
$restrictedDeniedLawyerEmail = null;
$restrictedPendingLawyerEmail = null;
$fixtureSlug = 'http-fixture-'.bin2hex(random_bytes(12));
$foreignSlug = 'http-foreign-'.bin2hex(random_bytes(12));
$fixtureLawyerId = null;
$foreignLawyerId = null;
$otherUserId = null;
$updatedLawyerPassword = 'Synthetic-New-Password-8195!';
$credentialDocumentId = null;
$credentialTestPath = null;
$credentialUploadSourcePath = null;
$credentialDirectoryCreated = false;
$testContactMessageId = null;
$syntheticReviewId = null;
$adminCreatedClientId = null;
$adminCreatedLawyerId = null;
$adminCreatedLawyerEmail = null;
$adminCreatedSpecializationId = null;
$adminCreatedStaffId = null;
$adminCreatedStaffEmail = null;
$managedClientEmail = null;
$restrictedAdminUserId = null;
$restrictedAdminClient = null;
$adminUserId = null;
$testNotificationIds = [];
$caseAssistantTaskId = null;
$password = bin2hex(random_bytes(16));
$clientPassword = $password;
$clientForAvailability = null;
$otherClient = null;
$clientRevocationSession = null;
$lawyerRevocationSession = null;
$acceptedId = null;
try {
    [$status] = request($client, '/dashboard');
    check($status === 302, 'Anonymous dashboard did not redirect.');
    [$status] = request($client, '/route-that-does-not-exist');
    check($status === 404, 'Unknown native PHP routes did not return HTTP 404.');
    [$status, , $body] = request($client, '/register/client');
    check($status === 200, 'Registration form unavailable.');
    $token = csrf($body);
    [$status] = request($client, '/register', ['_token' => 'invalid']);
    check($status === 419, 'Invalid CSRF token was accepted.');
    [$status, $headers] = request($client, '/register', [
        '_token' => $token, 'name' => 'Synthetic Client', 'email' => $email, 'role' => 'client',
        'password' => $clientPassword, 'password_confirmation' => $clientPassword,
    ]);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $headers) === 1, 'Registration did not authenticate and redirect.');
    $select = $db->prepare('SELECT id FROM users WHERE email = ? AND role = ?');
    $select->execute([$email, 'client']);
    $clientId = $select->fetchColumn();
    check($clientId !== false, 'Registration did not create an account.');
    $clientVersionQuery = $db->prepare('SELECT auth_version FROM users WHERE id = ?');
    $clientVersionQuery->execute([$clientId]);
    $clientAuthVersion = (int) $clientVersionQuery->fetchColumn();
    $clientRevocationSession = newHttpClient('127.0.0.5');
    [$status, , $secondClientLoginPage] = request($clientRevocationSession, '/login/client');
    check($status === 200, 'Second synthetic client login form was unavailable.');
    [$status, $headers] = request($clientRevocationSession, '/login', [
        '_token' => csrf($secondClientLoginPage), 'email' => $email, 'password' => $clientPassword, 'role' => 'client',
    ]);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $headers) === 1,
        'Second synthetic client session could not authenticate.');
    [$status] = request($clientRevocationSession, '/dashboard');
    check($status === 200, 'Second synthetic client session was not active before password change.');
    [$status, , $clientProfile] = request($client, '/profile');
    check($status === 200 && str_contains($clientProfile, 'name="phone"')
        && str_contains($clientProfile, 'name="new_password_confirmation"'), 'Client profile editor was unavailable.');
    [$status] = request($client, '/profile', [
        '_token' => 'invalid', '_method' => 'PUT', 'name' => 'Synthetic Client', 'email' => $email,
    ]);
    check($status === 419, 'Client profile accepted an invalid CSRF token.');
    $newClientPassword = 'Synthetic-Client-New-Password-8195!';
    [$status, , $clientProfile] = request($client, '/profile', [
        '_token' => csrf($clientProfile), '_method' => 'PUT', 'name' => 'Synthetic Client', 'email' => $email,
        'phone' => '0000000100', 'city' => 'Synthetic Client City', 'current_password' => 'incorrect',
        'new_password' => $newClientPassword, 'new_password_confirmation' => $newClientPassword,
    ]);
    check($status === 200 && str_contains($clientProfile, 'field-error'), 'Client password change accepted an incorrect current password.');
    $clientRememberExpires = time() + 3600;
    $clientRememberToken = bin2hex(random_bytes(32));
    $clientRememberCookie = $clientId.':'.$clientRememberExpires.':'.$clientRememberToken;
    $setRememberToken = $db->prepare('UPDATE users SET remember_token = ? WHERE id = ?');
    $setRememberToken->execute([
        hash('sha256', $clientRememberExpires.':'.$clientRememberToken),
        $clientId,
    ]);
    [$status] = replayRememberCookie($clientRememberCookie, '/dashboard');
    check($status === 200, 'Synthetic client remember-me cookie was not valid before password change.');
    [$status, $headers] = request($client, '/profile', [
        '_token' => csrf($clientProfile), '_method' => 'PUT', 'name' => 'Synthetic Client', 'email' => $email,
        'phone' => '0000000100', 'city' => 'Synthetic Client City', 'current_password' => $clientPassword,
        'new_password' => $newClientPassword, 'new_password_confirmation' => $newClientPassword,
    ]);
    check($status === 303 && preg_match('~^Location: /profile\r?$~mi', $headers) === 1, 'Valid client profile update did not redirect.');
    $clientAccount = $db->prepare('SELECT phone, city, password, remember_token, auth_version FROM users WHERE id = ? AND role = \'client\'');
    $clientAccount->execute([$clientId]);
    $savedClientAccount = $clientAccount->fetch(PDO::FETCH_ASSOC);
    check($savedClientAccount !== false && $savedClientAccount['phone'] === '0000000100'
        && $savedClientAccount['city'] === 'Synthetic Client City'
        && password_verify($newClientPassword, $savedClientAccount['password']), 'Client profile changes were not persisted safely.');
    check((int) $savedClientAccount['auth_version'] === $clientAuthVersion + 1,
        'Client password change did not increment the session version.');
    check($savedClientAccount['remember_token'] === null, 'Client password change did not revoke the existing remember-me token.');
    [$status] = replayRememberCookie($clientRememberCookie, '/dashboard');
    check($status === 302, 'A stolen client remember-me cookie restored the account after password change.');
    [$status] = request($client, '/profile');
    check($status === 200, 'The client session that changed its password was not retained.');
    [$status] = request($clientRevocationSession, '/dashboard');
    check($status === 302, 'A second active client session remained authenticated after password change.');
    $clientPassword = $newClientPassword;
    [, , $home] = request($client, '/');
    check(preg_match('/<meta name="csrf-token" content="([a-f0-9]{64})"/', $home, $csrfMatch) === 1, 'Homepage chatbot CSRF token missing.');
    [$status] = requestJson($client, '/ai-assistant/reset', [], 'invalid');
    check($status === 419, 'Legal chatbot accepted an invalid CSRF token.');
    [$status, , $reset] = requestJson($client, '/ai-assistant/reset', [], $csrfMatch[1]);
    $resetPayload = json_decode($reset, true);
    check($status === 200 && is_array($resetPayload) && ($resetPayload['ok'] ?? false) === true, 'Legal chatbot session reset failed.');
    $insert = $db->prepare('INSERT INTO lawyers (slug, name, specialization, city, languages, summary, biography, verification_status, verified_at, account_status, is_demo, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, 0, NOW(), NOW())');
    $insert->execute([$fixtureSlug, 'Synthetic Profile', 'Contract Law', 'Synthetic City', '[]', 'Synthetic summary', 'Synthetic biography', 'approved', 'active']);
    $fixtureLawyerId = $db->lastInsertId();
    $db->prepare('UPDATE lawyers SET is_featured = 1 WHERE id = ?')->execute([$fixtureLawyerId]);
    [$status, , $clientHome] = request($client, '/');
    check($status === 200 && str_contains($clientHome, 'id="hero-q"')
        && str_contains($clientHome, 'name="specialization"') && str_contains($clientHome, 'Synthetic Profile')
        && str_contains($clientHome, 'href="/lawyers?specialization=Contract+Law"'),
        'Authenticated client homepage search, featured profile, or category filtering was unavailable.');
    [$status, , $clientSpecializations] = request($client, '/specializations');
    check($status === 200 && str_contains($clientSpecializations, 'Synthetic Profile')
        && str_contains($clientSpecializations, 'href="/lawyers?specialization=Contract+Law"'),
        'Authenticated specializations page did not show featured profiles or filtered category links.');
    [$status, , $questionnairePage] = request($client, '/questionnaire');
    [$status, $questionnaireHeaders] = request($client, '/questionnaire', [
        '_token' => csrf($questionnairePage),
        'legal_need' => 'I need help with a supplier contract agreement.',
        'urgency' => 'soon',
        'location' => 'Synthetic City',
        'matters' => ['Contract Law'],
    ]);
    check($status === 303 && str_contains($questionnaireHeaders, '/questionnaire'),
        'Questionnaire did not save its synthetic recommendation preferences.');
    [$status, , $recommendationDashboard] = request($client, '/dashboard');
    check($status === 200 && str_contains($recommendationDashboard, 'Synthetic Profile'),
        'Questionnaire recommendations did not return a matching verified lawyer.');
    [$status, , $directory] = request($client, '/lawyers?q=Synthetic');
    check($status === 200 && str_contains($directory, 'Synthetic Profile'), 'Client lawyer directory search failed (HTTP '.$status.'): '.substr(strip_tags($directory), 0, 800));
    [$status] = request($client, '/lawyers?language=English&sort=price');
    check($status === 200, 'Lawyer directory language/price filters failed.');
    [$status] = request($client, '/lawyers?specialization=Contract%20Law&location=Synthetic%20City&experience=0');
    check($status === 200, 'Lawyer directory specialization/location/experience filters failed.');
    [$status, , $profile] = request($client, '/lawyers/'.$fixtureSlug);
    check($status === 200 && str_contains($profile, 'Synthetic biography'), 'Lawyer profile did not load from MySQL.');
    [$status, , $saveForm] = request($client, '/lawyers/'.$fixtureSlug.'/save');
    check($status === 200 && str_contains($saveForm, 'method="POST"'), 'Save-lawyer confirmation page was unavailable.');
    [$status, $headers] = request($client, '/lawyers/'.$fixtureSlug.'/save', ['_token' => csrf($saveForm)]);
    check($status === 303 && preg_match('~^Location: /lawyers/'.$fixtureSlug.'\r?$~mi', $headers) === 1, 'Saving a lawyer did not return to the profile.');
    $savedLawyer = $db->prepare('SELECT id FROM saved_lawyers WHERE user_id = ? AND lawyer_id = ?');
    $savedLawyer->execute([$clientId, $fixtureLawyerId]);
    $savedLawyerId = $savedLawyer->fetchColumn();
    check($savedLawyerId !== false, 'Lawyer profile was not saved to MySQL.');
    [$status, , $savedPage] = request($client, '/saved-lawyers');
    check($status === 200 && str_contains($savedPage, 'Synthetic Profile'), 'Saved-lawyers page did not show the current client records.');
    [$status, , $comparePage] = request($client, '/saved-lawyers/compare?ids='.$fixtureLawyerId);
    check($status === 200 && str_contains($comparePage, 'Synthetic Profile') && str_contains($comparePage, 'comparison-table'), 'Saved-lawyer comparison did not show a saved profile.');
    $deleteSavedLawyer = $db->prepare('DELETE FROM saved_lawyers WHERE id = ? AND user_id = ?');
    $deleteSavedLawyer->execute([$savedLawyerId, $clientId]);
    [$status, , $consultationForm] = request($client, '/lawyers/'.$fixtureSlug.'/consultation');
    check($status === 200 && str_contains($consultationForm, 'appointment_at'), 'Consultation request form was unavailable.');
    [$status] = request($client, '/lawyers/'.$fixtureSlug.'/consultation', [
        '_token' => csrf($consultationForm), 'message' => 'Too short', 'appointment_at' => '2000-01-01T10:00',
    ]);
    check($status === 303, 'Invalid consultation form did not return to the form.');
    [$status, , $consultationForm] = request($client, '/lawyers/'.$fixtureSlug.'/consultation');
    check($status === 200 && str_contains($consultationForm, 'field-error'), 'Consultation validation errors were not displayed.');
    $appointmentAt = (new DateTimeImmutable('+1 hour'))->format('Y-m-d\TH:i');
    [$status, $headers] = request($client, '/lawyers/'.$fixtureSlug.'/consultation', [
        '_token' => csrf($consultationForm), 'message' => 'Synthetic consultation request with enough details.', 'appointment_at' => $appointmentAt,
    ]);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $headers) === 1, 'Valid consultation request did not reach the client dashboard.');
    $verifyConsultation = $db->prepare('SELECT id FROM consultation_requests WHERE user_id = ? AND lawyer_id = ? AND message = ?');
    $verifyConsultation->execute([$clientId, $fixtureLawyerId, 'Synthetic consultation request with enough details.']);
    $consultationId = $verifyConsultation->fetchColumn();
    check($consultationId !== false, 'Consultation request was not saved to MySQL.');
    [$status, , $appointmentHistory] = request($client, '/appointments');
    check($status === 200 && str_contains($appointmentHistory, 'Synthetic consultation request with enough details.')
        && str_contains($appointmentHistory, 'appointment_at'),
        'Client appointment history did not display the persisted request or pending edit form.');
    [$status] = request($client, '/consultation-requests/'.$consultationId, [
        '_token' => 'invalid', '_method' => 'PATCH', 'message' => 'Synthetic edited consultation request.',
        'appointment_at' => (new DateTimeImmutable('+2 hours'))->format('Y-m-d\TH:i'),
    ]);
    check($status === 419, 'Client appointment edit accepted an invalid CSRF token.');
    [$status, $headers] = request($client, '/consultation-requests/'.$consultationId, [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH', 'message' => 'Too short',
        'appointment_at' => '2000-01-01T10:00',
    ]);
    check($status === 303 && str_contains($headers, '/appointments?edit='.$consultationId),
        'Invalid client appointment edit did not return to the owning history form.');
    [$status, , $appointmentHistory] = request($client, '/appointments?edit='.$consultationId);
    check($status === 200 && substr_count($appointmentHistory, 'class="field-error"') >= 2,
        'Client appointment edit validation errors were not displayed.');
    $editedAppointmentAt = (new DateTimeImmutable('+2 hours', new DateTimeZone('UTC')))->format('Y-m-d\TH:i');
    [$status, $headers] = request($client, '/consultation-requests/'.$consultationId, [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
        'message' => 'Synthetic consultation request updated by its owner.',
        'appointment_at' => $editedAppointmentAt,
    ]);
    check($status === 303 && preg_match('~^Location: /appointments\r?$~mi', $headers) === 1,
        'Valid client appointment edit did not redirect to appointment history.');
    $editedAppointment = $db->prepare('SELECT message, appointment_at, status FROM consultation_requests WHERE id = ? AND user_id = ?');
    $editedAppointment->execute([$consultationId, $clientId]);
    $savedAppointment = $editedAppointment->fetch(PDO::FETCH_ASSOC);
    check($savedAppointment !== false && $savedAppointment['message'] === 'Synthetic consultation request updated by its owner.'
        && $savedAppointment['status'] === 'pending'
        && $savedAppointment['appointment_at'] === (new DateTimeImmutable($editedAppointmentAt, new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
        'Client appointment changes did not persist while preserving pending status.');
    [$status, , $appointmentHistory] = request($client, '/appointments');
    [$status, $headers] = request($client, '/consultation-requests/'.$consultationId.'/cancel', [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
    ]);
    check($status === 303 && preg_match('~^Location: /appointments\r?$~mi', $headers) === 1,
        'Client could not cancel their pending appointment.');
    $verifyConsultation->execute([$clientId, $fixtureLawyerId, 'Synthetic consultation request updated by its owner.']);
    $consultationId = $verifyConsultation->fetchColumn();
    $cancelledAppointment = $db->prepare('SELECT status FROM consultation_requests WHERE id = ? AND user_id = ?');
    $cancelledAppointment->execute([$consultationId, $clientId]);
    check($cancelledAppointment->fetchColumn() === 'cancelled', 'Client appointment cancellation was not persisted.');
    $deleteConsultation = $db->prepare('DELETE FROM consultation_requests WHERE id = ? AND user_id = ? AND message = ?');
    $deleteConsultation->execute([$consultationId, $clientId, 'Synthetic consultation request updated by its owner.']);
    $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
    $insert->execute(['Synthetic Other', $otherEmail, 'client', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $otherUserId = (int) $db->lastInsertId();
    $otherId = $otherUserId;
    $insert = $db->prepare('INSERT INTO saved_lawyers (user_id, lawyer_id, created_at, updated_at) VALUES (?, ?, NOW(), NOW())');
    $insert->execute([$clientId, $fixtureLawyerId]);
    $insert = $db->prepare('INSERT INTO consultation_requests (user_id, lawyer_id, message, status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic own consultation', 'completed']);
    $completedId = $db->lastInsertId();
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic pending consultation', 'pending']);
    $pendingId = $db->lastInsertId();
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic accepted consultation', 'accepted']);
    $acceptedId = $db->lastInsertId();
    $insert->execute([$otherId, $fixtureLawyerId, 'Synthetic private consultation', 'completed']);
    $otherId = $db->lastInsertId();
    $otherClient = curl_init();
    curl_setopt_array($otherClient, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_INTERFACE => '127.0.0.4',
    ]);
    [, , $otherLoginForm] = request($otherClient, '/login');
    [$status] = request($otherClient, '/login', [
        '_token' => csrf($otherLoginForm), 'email' => $otherEmail, 'password' => $password, 'role' => 'client',
    ]);
    check($status === 303, 'Synthetic second client could not log in for appointment ownership checks.');
    [$status, , $otherHistory] = request($otherClient, '/appointments');
    check($status === 200 && ! str_contains($otherHistory, 'Synthetic pending consultation'),
        'Appointment history exposed another client’s request.');
    [$status] = request($otherClient, '/consultation-requests/'.$pendingId, [
        '_token' => csrf($otherHistory), '_method' => 'PATCH',
        'message' => 'Synthetic unauthorized edit attempt against another client request.',
        'appointment_at' => (new DateTimeImmutable('+3 hours', new DateTimeZone('UTC')))->format('Y-m-d\TH:i'),
    ]);
    check($status === 404, 'A different client edited an appointment they do not own.');
    [$status] = request($otherClient, '/consultation-requests/'.$pendingId.'/cancel', [
        '_token' => csrf($otherHistory), '_method' => 'PATCH',
    ]);
    check($status === 404, 'A different client cancelled an appointment they do not own.');
    request($otherClient, '/logout', ['_token' => csrf($otherHistory)]);
    [, , $appointmentHistory] = request($client, '/appointments');
    [$status] = request($client, '/consultation-requests/'.$completedId, [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
        'message' => 'Synthetic completed appointment edit must be rejected.',
        'appointment_at' => (new DateTimeImmutable('+3 hours', new DateTimeZone('UTC')))->format('Y-m-d\TH:i'),
    ]);
    check($status === 303, 'Client completed appointment edit was not rejected cleanly.');
    $cancelledAccepted = $db->prepare('SELECT status FROM consultation_requests WHERE id = ?');
    $cancelledAccepted->execute([$acceptedId]);
    check($cancelledAccepted->fetchColumn() === 'accepted', 'A completed appointment edit changed the request.');
    [, , $appointmentHistory] = request($client, '/appointments');
    [$status] = request($client, '/consultation-requests/'.$acceptedId.'/cancel', [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
    ]);
    $cancelledAccepted->execute([$acceptedId]);
    check($status === 303 && $cancelledAccepted->fetchColumn() === 'cancelled',
        'Client could not cancel an accepted appointment.');
    [$status, , $dashboard] = request($client, '/dashboard');
    check($status === 200 && str_contains($dashboard, 'Synthetic Profile') && str_contains($dashboard, 'Synthetic own consultation'), 'Client dashboard did not render saved data.');
    check(! str_contains($dashboard, 'Synthetic private consultation'), 'Client dashboard exposed another client consultation.');
    $reviewToken = csrf($dashboard);
    [$status, , $inbox] = request($client, '/messages');
    check($status === 200 && str_contains($inbox, 'Synthetic own consultation') && ! str_contains($inbox, 'Synthetic private consultation'), 'Client inbox is not correctly scoped.');
    [$status] = request($client, '/consultation-requests/'.$otherId.'/messages');
    check($status === 403, 'Client accessed another client conversation.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/messages', ['_token' => 'invalid', 'body' => 'Synthetic message']);
    check($status === 419, 'Conversation accepted invalid CSRF.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/messages', ['_token' => $reviewToken, 'body' => '  ']);
    check($status === 303, 'Empty message did not return to conversation.');
    [$status, , $conversation] = request($client, '/consultation-requests/'.$completedId.'/messages');
    check($status === 200 && str_contains($conversation, 'field-error'), 'Message validation error was not shown.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/messages', ['_token' => $reviewToken, 'body' => str_repeat('a', 5001)]);
    check($status === 303, 'Oversized message did not return to conversation.');
    [$status, $headers] = request($client, '/consultation-requests/'.$completedId.'/messages', ['_token' => $reviewToken, 'body' => 'Synthetic client message <test>']);
    check($status === 303 && str_contains($headers, '/consultation-requests/'.$completedId.'/messages'), 'Client message was not sent.');
    [$status, , $conversation] = request($client, '/consultation-requests/'.$completedId.'/messages');
    check($status === 200 && str_contains($conversation, 'Synthetic client message &lt;test&gt;') && ! str_contains($conversation, 'field-error'), 'Client message was not displayed safely.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/review', ['_token' => 'invalid', 'rating' => '4']);
    check($status === 419, 'Review accepted invalid CSRF.');
    [$status] = request($client, '/consultation-requests/'.$otherId.'/review', ['_token' => $reviewToken, 'rating' => '4']);
    check($status === 404, 'Review accepted another client consultation.');
    [$status] = request($client, '/consultation-requests/'.$pendingId.'/review', ['_token' => $reviewToken, 'rating' => '4']);
    check($status === 403, 'Review accepted an incomplete consultation.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/review', ['_token' => $reviewToken, 'rating' => '6']);
    check($status === 422, 'Review accepted an invalid rating.');
    [$status, $headers] = request($client, '/consultation-requests/'.$completedId.'/review', ['_token' => $reviewToken, 'rating' => '4', 'comment' => 'Synthetic review']);
    check($status === 303 && str_contains($headers, '/lawyers/'.$fixtureSlug), 'Review did not save and redirect.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/review', ['_token' => $reviewToken, 'rating' => '4']);
    check($status === 409, 'Duplicate review was accepted.');
    [$status, , $dashboard] = request($client, '/dashboard');
    check($status === 200 && str_contains($dashboard, '4 / 5'), 'Client dashboard did not display the saved review.');
    [$status] = request($client, '/lawyer/dashboard');
    check($status === 403, 'Client accessed the lawyer area.');
    [$status] = request($client, '/lawyer/appointments');
    check($status === 403, 'Client accessed lawyer appointments.');
    [$status] = request($client, '/lawyer/clients');
    check($status === 403, 'Client accessed lawyer client records.');
    [$status] = request($client, '/lawyer/reviews');
    check($status === 403, 'Client accessed lawyer reviews.');
    [$status] = request($client, '/lawyer/settings');
    check($status === 403, 'Client accessed lawyer settings.');
    [$status] = request($client, '/lawyer/availability');
    check($status === 403, 'Client accessed lawyer availability management.');
    [$status] = request($client, '/admin/reviews');
    check($status === 403, 'Client accessed administrator review moderation.');
    [$status] = request($client, '/admin/contact-messages');
    check($status === 403, 'Client accessed administrator contact messages.');
    [$status] = request($client, '/admin/reviews/1', [
        '_token' => csrf($dashboard), '_method' => 'PATCH', 'is_visible' => '0',
    ]);
    check($status === 403, 'Client modified a review through a direct POST request.');
    [$status] = request($client, '/admin/contact-messages/1', [
        '_token' => csrf($dashboard), '_method' => 'PATCH', 'status' => 'closed',
    ]);
    check($status === 403, 'Client modified a contact message through a direct POST request.');
    [$status, , $body] = request($client, '/');
    check($status === 200 && str_contains($body, 'action="/logout"'), 'Authenticated navigation missing.');
    [$status] = request($client, '/logout', ['_token' => csrf($body)]);
    check($status === 303, 'Logout failed.');
    [$status] = request($client, '/dashboard');
    check($status === 302, 'Logout did not protect dashboard.');
    [$status, , $body] = request($client, '/login');
    check($status === 200, 'Login form unavailable.');
    [$status] = request($client, '/login', ['_token' => csrf($body), 'email' => $email, 'password' => bin2hex(random_bytes(16)), 'role' => 'client']);
    check($status === 303, 'Invalid login did not redirect to form.');
    [$status, , $body] = request($client, '/login');
    check($status === 200 && str_contains($body, 'field-error'), 'Invalid login error was not shown.');
    [$status, $headers] = request($client, '/login', ['_token' => csrf($body), 'email' => $email, 'password' => $clientPassword, 'role' => 'client', 'remember' => 'on']);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $headers) === 1, 'Login failed.');
    $rememberCookie = null;
    foreach (curl_getinfo($client, CURLINFO_COOKIELIST) as $cookie) {
        $fields = explode("\t", $cookie);
        if (($fields[5] ?? '') === 'counsel_php_remember') {
            $rememberCookie = $fields[6];
        }
    }
    check(is_string($rememberCookie), 'Remember-me cookie was not set.');
    curl_setopt($client, CURLOPT_COOKIELIST, 'SESS');
    [$status, , $body] = request($client, '/');
    check($status === 200 && str_contains($body, 'action="/logout"'), 'Remember-me did not restore the session.');
    $sessionCookie = null;
    foreach (curl_getinfo($client, CURLINFO_COOKIELIST) as $cookie) {
        $fields = explode("\t", $cookie);
        if (($fields[5] ?? '') === 'counsel_php_session') {
            $sessionCookie = $fields[6];
        }
    }
    check(is_string($sessionCookie), 'Restored session cookie was not set.');
    $logoutClient = curl_init();
    curl_setopt_array($logoutClient, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_COOKIE => 'counsel_php_session='.$sessionCookie,
    ]);
    [$status] = request($logoutClient, '/logout', ['_token' => csrf($body)]);
    curl_close($logoutClient);
    check($status === 303, 'Remembered session logout failed.');
    curl_setopt($client, CURLOPT_COOKIELIST, 'SESS');
    [$status] = request($client, '/dashboard');
    check($status === 302, 'Remember-me persisted after logout.');
    $replay = curl_init();
    curl_setopt_array($replay, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_COOKIE => 'counsel_php_remember='.$rememberCookie,
    ]);
    [$status] = request($replay, '/dashboard');
    curl_close($replay);
    check($status === 302, 'Remember-me token was not revoked after logout.');

    [$status] = request($client, '/lawyer/dashboard');
    check($status === 302, 'Anonymous lawyer dashboard did not redirect.');
    [$status, , $body] = request($client, '/register/lawyer');
    check($status === 200, 'Lawyer registration form unavailable.');
    [$status, $headers] = request($client, '/register', [
        '_token' => csrf($body), 'name' => 'Synthetic Lawyer', 'email' => $lawyerEmail, 'role' => 'lawyer',
        'password' => $password, 'password_confirmation' => $password,
    ]);
    check($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1, 'Lawyer registration did not preserve the intended destination.');
    $select = $db->prepare('SELECT id FROM users WHERE email = ? AND role = ?');
    $select->execute([$lawyerEmail, 'lawyer']);
    $lawyerUserId = $select->fetchColumn();
    check($lawyerUserId !== false, 'Lawyer registration did not create an account.');
    [$status, , $lawyerDashboard] = request($client, '/lawyer/dashboard');
    check($status === 200 && ! str_contains($lawyerDashboard, 'Synthetic Profile'), 'Lawyer dashboard without a profile failed.');
    [$status, $headers] = request($client, '/lawyer/availability');
    check($status === 303 && preg_match('~^Location: /lawyer/profile/edit\r?$~mi', $headers) === 1,
        'Availability management without a profile did not return to profile creation.');
    [$status] = request($client, '/saved-lawyers');
    check($status === 403, 'Lawyer accessed the client saved-lawyers page.');
    [$status] = request($client, '/profile');
    check($status === 403, 'Lawyer accessed the client profile editor.');
    [$status, , $profileForm] = request($client, '/lawyer/profile/edit');
    check($status === 200 && str_contains($profileForm, 'name="specialization"'), 'New lawyer profile form was unavailable.');
    $profileFormData = [
        '_token' => csrf($profileForm), '_method' => 'PUT', 'name' => 'Synthetic New Profile',
        'title' => 'Synthetic Attorney', 'specialization' => 'Contract Law', 'city' => 'Synthetic City',
        'years_experience' => '2', 'languages' => 'English, Albanian', 'consultation_fee' => '175',
        'summary' => 'A synthetic profile summary for the website integration test.',
        'biography' => 'Too short', 'specialization_description' => 'Contract advice',
        'services' => 'Consultations', 'qualifications' => 'Synthetic qualification',
        'education' => 'Synthetic university', 'public_email' => 'new-lawyer@example.invalid',
        'phone' => '0000000000', 'photo_url' => '',
    ];
    [$status, $headers] = request($client, '/lawyer/profile', $profileFormData);
    check($status === 303 && preg_match('~^Location: /lawyer/profile/edit\r?$~mi', $headers) === 1, 'Invalid lawyer profile was not returned to its form.');
    [$status, , $profileForm] = request($client, '/lawyer/profile/edit');
    check($status === 200 && str_contains($profileForm, 'field-error'), 'Lawyer profile validation error was not shown.');
    $createProfile = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL');
    $createProfile->execute([$lawyerUserId]);
    check($createProfile->fetchColumn() === false, 'Invalid profile data created a lawyer record.');
    $profileFormData['biography'] = 'Synthetic lawyer biography with enough characters for profile creation and validation.';
    $profileFormData['_token'] = csrf($profileForm);
    [$status, $headers] = request($client, '/lawyer/profile', $profileFormData);
    check($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1, 'New lawyer profile was not saved.');
    $createProfile->execute([$lawyerUserId]);
    $createdProfileId = $createProfile->fetchColumn();
    check($createdProfileId !== false, 'New lawyer profile was not connected to its account.');
    $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?');
    $delete->execute(['App\\Models\\Lawyer', $createdProfileId]);
    $delete = $db->prepare('DELETE FROM lawyers WHERE id = ? AND user_id = ?');
    $delete->execute([$createdProfileId, $lawyerUserId]);
    [$status, , $lawyerClients] = request($client, '/lawyer/clients');
    check($status === 200 && ! str_contains($lawyerClients, 'Synthetic Client'), 'Lawyer without a profile exposed client records.');
    $update = $db->prepare('UPDATE lawyers SET user_id = ? WHERE id = ?');
    $update->execute([$lawyerUserId, $fixtureLawyerId]);
    $availabilityDate = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+3 days');
    $availabilityWeekday = (int) $availabilityDate->format('w');
    [$status, , $availabilityPage] = request($client, '/lawyer/availability');
    check($status === 200 && str_contains($availabilityPage, 'name="enabled[]"'),
        'Lawyer weekly availability form was unavailable.');
    [$status] = request($client, '/lawyer/availability', [
        '_token' => 'invalid', '_method' => 'PUT', 'enabled' => [(string) $availabilityWeekday],
        'start' => [$availabilityWeekday => '09:00'], 'end' => [$availabilityWeekday => '17:00'],
    ]);
    check($status === 419, 'Lawyer availability accepted an invalid CSRF token.');
    [$status, , $availabilityPage] = request($client, '/lawyer/availability', [
        '_token' => csrf($availabilityPage), '_method' => 'PUT', 'enabled' => [(string) $availabilityWeekday],
        'start' => [$availabilityWeekday => '18:00'], 'end' => [$availabilityWeekday => '09:00'],
    ]);
    check($status === 200 && str_contains($availabilityPage, 'field-error'), 'Invalid weekly availability was accepted.');
    [$status, $headers] = request($client, '/lawyer/availability', [
        '_token' => csrf($availabilityPage), '_method' => 'PUT', 'enabled' => [(string) $availabilityWeekday],
        'start' => [$availabilityWeekday => '09:00'], 'end' => [$availabilityWeekday => '17:00'],
    ]);
    check($status === 303 && preg_match('~^Location: /lawyer/availability\r?$~mi', $headers) === 1,
        'Valid weekly availability did not save.');
    $savedAvailability = $db->prepare('SELECT weekday, start_time, end_time FROM lawyer_availability WHERE lawyer_id = ?');
    $savedAvailability->execute([$fixtureLawyerId]);
    $availabilityRow = $savedAvailability->fetch(PDO::FETCH_ASSOC);
    check($availabilityRow !== false && (int) $availabilityRow['weekday'] === $availabilityWeekday
        && $availabilityRow['start_time'] === '09:00:00' && $availabilityRow['end_time'] === '17:00:00',
        'Weekly availability was not persisted in MySQL.');
    $clientForAvailability = curl_init();
    curl_setopt_array($clientForAvailability, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_TIMEOUT => 10,
        CURLOPT_INTERFACE => '127.0.0.3',
    ]);
    [$status, , $clientLogin] = request($clientForAvailability, '/login');
    [$status, $loginHeaders] = request($clientForAvailability, '/login', [
        '_token' => csrf($clientLogin), 'email' => $email, 'password' => $clientPassword, 'role' => 'client',
    ]);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $loginHeaders) === 1,
        'Synthetic client could not log in for availability booking tests.');
    [$status, , $publicProfile] = request($clientForAvailability, '/lawyers/'.$fixtureSlug);
    check($status === 200 && str_contains($publicProfile, '09:00–17:00 UTC'),
        'Public lawyer profile did not show weekly availability (HTTP '.$status.'): '.substr(strip_tags($publicProfile), 0, 300));
    $validAvailabilityTime = $availabilityDate->setTime(10, 0)->format('Y-m-d\TH:i');
    $invalidAvailabilityTime = $availabilityDate->setTime(18, 0)->format('Y-m-d\TH:i');
    [$status, , $consultationForm] = request($clientForAvailability, '/lawyers/'.$fixtureSlug.'/consultation');
    $outsideMessage = 'Synthetic request outside the configured lawyer availability.';
    [$status, $outsideHeaders] = request($clientForAvailability, '/lawyers/'.$fixtureSlug.'/consultation', [
        '_token' => csrf($consultationForm), 'message' => $outsideMessage, 'appointment_at' => $invalidAvailabilityTime,
    ]);
    check($status === 303 && str_contains($outsideHeaders, '/consultation'), 'Out-of-hours appointment did not return to its form.');
    [$status, , $consultationForm] = request($clientForAvailability, '/lawyers/'.$fixtureSlug.'/consultation');
    check($status === 200 && str_contains($consultationForm, 'field-error'), 'Out-of-hours appointment was not rejected.');
    $outsideCount = $db->prepare('SELECT COUNT(*) FROM consultation_requests WHERE user_id = ? AND lawyer_id = ? AND message = ?');
    $outsideCount->execute([$clientId, $fixtureLawyerId, $outsideMessage]);
    check((int) $outsideCount->fetchColumn() === 0, 'Out-of-hours appointment was persisted.');
    $insideMessage = 'Synthetic request inside the configured lawyer availability.';
    [$status, $insideHeaders] = request($clientForAvailability, '/lawyers/'.$fixtureSlug.'/consultation', [
        '_token' => csrf($consultationForm), 'message' => $insideMessage, 'appointment_at' => $validAvailabilityTime,
    ]);
    check($status === 303 && preg_match('~^Location: /dashboard\r?$~mi', $insideHeaders) === 1,
        'Appointment within lawyer availability was rejected.');
    $insideRequest = $db->prepare('SELECT id FROM consultation_requests WHERE user_id = ? AND lawyer_id = ? AND message = ?');
    $insideRequest->execute([$clientId, $fixtureLawyerId, $insideMessage]);
    $insideRequestId = $insideRequest->fetchColumn();
    check($insideRequestId !== false, 'Appointment within lawyer availability was not persisted.');
    [, , $appointmentHistory] = request($clientForAvailability, '/appointments');
    [$status] = request($clientForAvailability, '/consultation-requests/'.$insideRequestId, [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
        'message' => 'Synthetic reschedule outside lawyer availability.',
        'appointment_at' => $invalidAvailabilityTime,
    ]);
    check($status === 303, 'Out-of-hours appointment edit did not return to appointment history.');
    [$status, , $appointmentHistory] = request($clientForAvailability, '/appointments?edit='.$insideRequestId);
    check($status === 200 && str_contains($appointmentHistory, 'class="field-error"'),
        'Out-of-hours appointment edit was not rejected with a visible validation error.');
    $insideRequest->execute([$clientId, $fixtureLawyerId, $insideMessage]);
    check($insideRequest->fetchColumn() !== false, 'Rejected out-of-hours appointment edit changed the saved request.');
    [$status, $headers] = request($clientForAvailability, '/consultation-requests/'.$insideRequestId, [
        '_token' => csrf($appointmentHistory), '_method' => 'PATCH',
        'message' => 'Synthetic reschedule inside lawyer availability.',
        'appointment_at' => $validAvailabilityTime,
    ]);
    check($status === 303 && preg_match('~^Location: /appointments\r?$~mi', $headers) === 1,
        'Valid appointment reschedule inside lawyer availability failed.');
    $insideRequest->execute([$clientId, $fixtureLawyerId, 'Synthetic reschedule inside lawyer availability.']);
    check($insideRequest->fetchColumn() !== false, 'Valid appointment reschedule did not persist.');
    $db->prepare('DELETE FROM consultation_requests WHERE id = ? AND user_id = ?')->execute([$insideRequestId, $clientId]);
    [$status, , $availabilityPage] = request($client, '/lawyer/availability');
    [$status] = request($client, '/lawyer/availability', [
        '_token' => csrf($availabilityPage), '_method' => 'PUT', 'enabled' => [],
        'start' => [], 'end' => [],
    ]);
    check($status === 303, 'Lawyer could not clear their weekly availability.');
    $availabilityCount = $db->prepare('SELECT COUNT(*) FROM lawyer_availability WHERE lawyer_id = ?');
    $availabilityCount->execute([$fixtureLawyerId]);
    check((int) $availabilityCount->fetchColumn() === 0, 'Clearing availability did not remove the saved weekly schedule.');
    $insert = $db->prepare('INSERT INTO lawyers (slug, name, specialization, city, languages, summary, biography, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([$foreignSlug, 'Synthetic Foreign Profile', 'Contract Law', 'Synthetic City', '[]', 'Synthetic summary', 'Synthetic biography']);
    $foreignLawyerId = $db->lastInsertId();
    $db->prepare('UPDATE lawyers SET verification_status = ?, verified_at = NOW(), account_status = ? WHERE id = ?')
        ->execute(['approved', 'active', $foreignLawyerId]);
    $insert = $db->prepare('INSERT INTO consultation_requests (user_id, lawyer_id, message, status, appointment_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
    $future = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
    $past = gmdate('Y-m-d H:i:s', time() - 86400);
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic future slot', 'pending', $future]);
    $futureId = $db->lastInsertId();
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic conflicting slot', 'pending', $future]);
    $conflictId = $db->lastInsertId();
    $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic past slot', 'pending', $past]);
    $pastId = $db->lastInsertId();
    $insert->execute([$clientId, $foreignLawyerId, 'Synthetic foreign slot', 'pending', null]);
    $foreignId = $db->lastInsertId();
    $insertUser = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
    $insertUser->execute(['Synthetic Foreign Client', $foreignClientEmail, 'client', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $insert->execute([$db->lastInsertId(), $foreignLawyerId, 'Synthetic unrelated slot', 'pending', null]);
    $insert = $db->prepare('INSERT INTO consultation_requests (user_id, lawyer_id, message, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW())');
    for ($i = 1; $i <= 13; $i++) {
        $insert->execute([$clientId, $fixtureLawyerId, 'Synthetic pagination '.$i, 'pending', sprintf('2001-01-%02d 00:00:00', $i)]);
    }
    [$status, , $appointments] = request($client, '/lawyer/appointments');
    check($status === 200 && str_contains($appointments, 'Synthetic future slot') && ! str_contains($appointments, 'Synthetic foreign slot'), 'Lawyer appointments are not correctly scoped.');
    [$status, , $lawyerClients] = request($client, '/lawyer/clients');
    check($status === 200 && str_contains($lawyerClients, 'Synthetic Client') && str_contains($lawyerClients, 'Synthetic Other'), 'Lawyer clients did not show clients with consultations.');
    check(! str_contains($lawyerClients, 'Synthetic Foreign Client'), 'Lawyer clients exposed another lawyer client.');
    check(str_contains($lawyerClients, '19 kërkesa për konsultim'), 'Lawyer client consultation count was incorrect.');
    [$status, , $lawyerDashboard] = request($client, '/lawyer/dashboard');
    check($status === 200 && str_contains($lawyerDashboard, 'Synthetic Profile') && str_contains($lawyerDashboard, 'Synthetic future slot'), 'Lawyer dashboard did not render profile and consultations.');
    check(! str_contains($lawyerDashboard, 'Synthetic foreign slot') && ! str_contains($lawyerDashboard, 'Synthetic Foreign Client'), 'Lawyer dashboard exposed another lawyer consultation.');
    check(str_contains($lawyerDashboard, '--profile-score: 34%'), 'Lawyer dashboard profile score was incorrect.');
    [$status, , $inbox] = request($client, '/lawyer/messages');
    check($status === 200 && str_contains($inbox, 'Synthetic client message &lt;test&gt;') && ! str_contains($inbox, 'Synthetic Foreign Client'), 'Lawyer inbox is not correctly scoped.');
    [$status] = request($client, '/consultation-requests/'.$foreignId.'/messages');
    check($status === 403, 'Lawyer accessed another lawyer conversation.');
    [$status] = request($client, '/consultation-requests/'.$foreignId.'/messages', ['_token' => csrf($inbox), 'body' => 'Synthetic forbidden message']);
    check($status === 403, 'Lawyer sent a message to another lawyer conversation.');
    [$status, , $conversation] = request($client, '/consultation-requests/'.$completedId.'/messages');
    check($status === 200 && str_contains($conversation, 'Synthetic client message &lt;test&gt;'), 'Lawyer could not read client message.');
    [$status, , $casesPage] = request($client, '/lawyer/cases');
    check($status === 200 && str_contains($casesPage, '/lawyer/cases/'.$completedId), 'Lawyer case assistant index did not list assigned consultations.');
    [$status, , $casePage] = request($client, '/lawyer/cases/'.$completedId);
    check($status === 200 && str_contains($casePage, 'data-case-assistant')
        && str_contains($casePage, 'Synthetic client message &lt;test&gt;'), 'Lawyer case detail did not render owned case records.');
    [$status] = request($client, '/lawyer/cases/'.$foreignId);
    check($status === 404, 'Lawyer opened a case assigned to another lawyer.');
    [$status] = request($client, '/lawyer/cases/'.$completedId.'/summary', [
        '_token' => 'invalid', 'consent' => '0',
    ]);
    check($status === 419, 'Case assistant accepted an invalid CSRF token.');
    [$status, , $caseConsentError] = request($client, '/lawyer/cases/'.$completedId.'/summary', [
        '_token' => csrf($casePage), 'consent' => '0',
    ]);
    check($status === 422, 'Case summary generation proceeded without explicit consent.');
    $groqConfigured = ! empty((require dirname(__DIR__).'/config.php')['chatbot']['groq_api_key']);
    if (! $groqConfigured) {
        [$status, , $groqConfigurationError] = request($client, '/lawyer/cases/'.$completedId.'/summary', [
            '_token' => csrf($casePage), 'consent' => '1',
        ]);
        check($status === 503 && str_contains($groqConfigurationError, 'GROQ_API_KEY'),
            'Missing Groq configuration was not explained without a provider fallback.');
    }
    [$status] = requestJson($client, '/lawyer/cases/'.$completedId.'/chat', [
        'consent' => false, 'message' => 'Synthetic question about this test case.',
    ], csrf($casePage));
    check($status === 422, 'Case chat proceeded without explicit consent.');
    [$status] = requestJson($client, '/lawyer/cases/'.$completedId.'/summary/save', [], csrf($casePage));
    check($status === 409, 'Case summary save succeeded without an AI draft in the session.');
    if (getenv('COUNSEL_TEST_LIVE_CASE_SUMMARY') === '1') {
        check($groqConfigured, 'Live case-summary HTTP test requires GROQ_API_KEY.');
        $summaryCount = $db->prepare('SELECT COUNT(*) FROM case_assistant_summaries WHERE consultation_request_id = ?');
        $summaryCount->execute([$completedId]);
        check((int) $summaryCount->fetchColumn() === 0, 'Synthetic case already had a saved summary before the live test.');
        [$status, , $summaryResponse] = request($client, '/lawyer/cases/'.$completedId.'/summary', [
            '_token' => csrf($casePage), 'consent' => '1',
        ]);
        $summaryPayload = json_decode($summaryResponse, true);
        $generatedSummary = is_array($summaryPayload) ? ($summaryPayload['summary'] ?? null) : null;
        check($status === 200 && is_array($generatedSummary)
            && is_string($generatedSummary['case_summary'] ?? null) && trim($generatedSummary['case_summary']) !== ''
            && is_string($generatedSummary['main_issue'] ?? null) && trim($generatedSummary['main_issue']) !== ''
            && in_array($generatedSummary['confidence'] ?? null, ['high', 'medium', 'low'], true),
            'Live case-summary HTTP generation did not return a validated summary.');
        [$status, , $saveResponse] = requestJson(
            $client,
            '/lawyer/cases/'.$completedId.'/summary/save',
            [],
            csrf($casePage),
        );
        $savePayload = json_decode($saveResponse, true);
        check($status === 200 && is_array($savePayload) && is_string($savePayload['message'] ?? null),
            'Lawyer could not approve and save the generated synthetic case summary.');
        $savedSummaryQuery = $db->prepare('SELECT summary, approved_at, lawyer_id
            FROM case_assistant_summaries WHERE consultation_request_id = ?');
        $savedSummaryQuery->execute([$completedId]);
        $savedSummary = $savedSummaryQuery->fetch(PDO::FETCH_ASSOC);
        $storedSummary = $savedSummary === false ? null : json_decode($savedSummary['summary'], true);
        $summaryMatches = is_array($storedSummary) && $storedSummary == $generatedSummary;
        $approvalRecorded = $savedSummary !== false && $savedSummary['approved_at'] !== null;
        $summaryOwnerMatches = $savedSummary !== false && (int) $savedSummary['lawyer_id'] === (int) $lawyerUserId;
        check($savedSummary !== false && $summaryMatches && $approvalRecorded && $summaryOwnerMatches,
            'Approved case summary persistence failed (content='.$summaryMatches
            .', approval='.$approvalRecorded.', owner='.$summaryOwnerMatches.').');
        [$status] = requestJson(
            $client,
            '/lawyer/cases/'.$completedId.'/summary/save',
            [],
            csrf($casePage),
        );
        $summaryCount->execute([$completedId]);
        check($status === 409 && (int) $summaryCount->fetchColumn() === 1,
            'A consumed case-summary draft was saved again or changed the existing record.');
    }
    $insertAssistantTask = $db->prepare("INSERT INTO case_assistant_tasks
        (consultation_request_id, lawyer_id, title, status, approved_at, created_at, updated_at)
        VALUES (?, ?, 'Synthetic case task', 'pending', NOW(), NOW(), NOW())");
    $insertAssistantTask->execute([$completedId, $lawyerUserId]);
    $caseAssistantTaskId = (int) $db->lastInsertId();
    [$status] = request($client, '/lawyer/cases/'.$completedId.'/tasks/'.$caseAssistantTaskId.'/complete', [
        '_token' => 'invalid', '_method' => 'PATCH',
    ]);
    check($status === 419, 'Case task completion accepted an invalid CSRF token.');
    [$status, $taskHeaders] = request($client, '/lawyer/cases/'.$completedId.'/tasks/'.$caseAssistantTaskId.'/complete', [
        '_token' => csrf($casePage), '_method' => 'PATCH',
    ]);
    check($status === 303 && str_contains($taskHeaders, '/lawyer/cases/'.$completedId), 'Lawyer could not complete an owned case task.');
    $assistantTask = $db->prepare('SELECT status, completed_at FROM case_assistant_tasks WHERE id = ? AND consultation_request_id = ? AND lawyer_id = ?');
    $assistantTask->execute([$caseAssistantTaskId, $completedId, $lawyerUserId]);
    $completedAssistantTask = $assistantTask->fetch(PDO::FETCH_ASSOC);
    check($completedAssistantTask !== false && $completedAssistantTask['status'] === 'completed'
        && $completedAssistantTask['completed_at'] !== null, 'Case task completion was not persisted.');
    [$status] = request($client, '/lawyer/cases/'.$foreignId.'/tasks/'.$caseAssistantTaskId.'/complete', [
        '_token' => csrf($casePage), '_method' => 'PATCH',
    ]);
    check($status === 404, 'Lawyer completed a task attached to another lawyer case.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/messages', ['_token' => csrf($conversation), 'body' => 'Synthetic lawyer reply']);
    check($status === 303, 'Lawyer reply was not sent.');
    [$status, , $conversation] = request($client, '/consultation-requests/'.$completedId.'/messages');
    check($status === 200 && str_contains($conversation, 'Synthetic lawyer reply'), 'Lawyer reply was not displayed.');
    $appointmentToken = csrf($appointments);
    [$status] = request($client, '/lawyer/appointments/'.$futureId.'/status', ['_token' => 'invalid', '_method' => 'PATCH', 'status' => 'accepted']);
    check($status === 419, 'Appointment accepted invalid CSRF.');
    [$status] = request($client, '/lawyer/appointments/'.$foreignId.'/status', ['_token' => $appointmentToken, '_method' => 'PATCH', 'status' => 'accepted']);
    check($status === 404, 'Lawyer changed another lawyer appointment.');
    [$status] = request($client, '/lawyer/appointments/'.$futureId.'/status', ['_token' => $appointmentToken, '_method' => 'PATCH', 'status' => 'invalid']);
    check($status === 422, 'Invalid appointment status was accepted.');
    [$status] = request($client, '/lawyer/appointments/'.$futureId.'/status', ['_token' => $appointmentToken, '_method' => 'PATCH', 'status' => 'accepted']);
    check($status === 303, 'Appointment status update did not redirect.');
    $checkStatus = $db->prepare('SELECT status FROM consultation_requests WHERE id = ?');
    $checkStatus->execute([$futureId]);
    check($checkStatus->fetchColumn() === 'accepted', 'Appointment status was not updated.');
    [$status] = request($client, '/lawyer/appointments/'.$conflictId.'/status', ['_token' => $appointmentToken, '_method' => 'PATCH', 'status' => 'accepted']);
    check($status === 303, 'Conflicting appointment did not return to appointments.');
    $checkStatus->execute([$conflictId]);
    check($checkStatus->fetchColumn() === 'pending', 'Conflicting appointment was accepted.');
    [$status, , $appointments] = request($client, '/lawyer/appointments');
    check($status === 200 && str_contains($appointments, 'flash-message-error'), 'Conflicting appointment error was not shown.');
    [$status] = request($client, '/lawyer/appointments/'.$pastId.'/status', ['_token' => csrf($appointments), '_method' => 'PATCH', 'status' => 'accepted']);
    check($status === 303, 'Past appointment did not return to appointments.');
    $checkStatus->execute([$pastId]);
    check($checkStatus->fetchColumn() === 'pending', 'Past appointment was accepted.');
    [$status, , $appointments] = request($client, '/lawyer/appointments?page=2');
    check($status === 200 && str_contains($appointments, 'Synthetic pagination 1'), 'Appointment pagination did not show the second page.');
    [$status, , $profileForm] = request($client, '/lawyer/profile/edit');
    check($status === 200 && str_contains($profileForm, 'Synthetic Profile'), 'Existing lawyer profile was not loaded for editing.');
    $profileFormData['name'] = 'Synthetic Profile Updated';
    $profileFormData['biography'] = 'Updated synthetic professional biography with more than forty characters for validation.';
    $profileFormData['_token'] = csrf($profileForm);
    [$status, $headers] = request($client, '/lawyer/profile', $profileFormData);
    check($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1, 'Existing lawyer profile update failed.');
    $profileData = $db->prepare('SELECT name, consultation_fee, languages, verification_status, verified_at FROM lawyers WHERE id = ? AND user_id = ?');
    $profileData->execute([$fixtureLawyerId, $lawyerUserId]);
    $savedProfile = $profileData->fetch(PDO::FETCH_ASSOC);
    check($savedProfile !== false && $savedProfile['name'] === 'Synthetic Profile Updated' && (int) $savedProfile['consultation_fee'] === 175, 'Lawyer profile fields were not updated in MySQL.');
    check(json_decode((string) $savedProfile['languages'], true) === ['English', 'Albanian'] && $savedProfile['verification_status'] === 'pending' && $savedProfile['verified_at'] === null, 'Lawyer profile edits did not normalize languages and reset verification.');
    [$status, , $reviewsPage] = request($client, '/lawyer/reviews');
    check($status === 200 && str_contains($reviewsPage, 'Synthetic review')
        && str_contains($reviewsPage, 'review-summary'), 'Lawyer reviews page did not show saved review data.');
    [$status, , $settingsPage] = request($client, '/lawyer/settings');
    check($status === 200 && str_contains($settingsPage, 'name="new_password_confirmation"')
        && str_contains($settingsPage, $lawyerEmail), 'Lawyer account settings form was unavailable.');
    [$status] = request($client, '/lawyer/settings', [
        '_token' => csrf($settingsPage), '_method' => 'PUT', 'name' => 'Synthetic Lawyer',
        'email' => $email, 'current_password' => '', 'new_password' => '', 'new_password_confirmation' => '',
    ]);
    check($status === 303, 'Duplicate lawyer account email was not returned to settings.');
    [$status, , $settingsPage] = request($client, '/lawyer/settings');
    check($status === 200 && str_contains($settingsPage, 'field-error'), 'Duplicate lawyer account email was accepted.');
    [$status] = request($client, '/lawyer/settings', [
        '_token' => csrf($settingsPage), '_method' => 'PUT', 'name' => 'Synthetic Lawyer',
        'email' => $lawyerEmail, 'current_password' => 'incorrect-current-password',
        'new_password' => $updatedLawyerPassword, 'new_password_confirmation' => $updatedLawyerPassword,
    ]);
    check($status === 303, 'Invalid current password was not returned to settings.');
    [$status, , $settingsPage] = request($client, '/lawyer/settings');
    check($status === 200 && (str_contains($settingsPage, 'The current password is incorrect.')
        || str_contains($settingsPage, 'Fjalëkalimi aktual nuk është i saktë.')), 'Invalid current password was not displayed.');
    [$status, $headers] = request($client, '/lawyer/settings', [
        '_token' => csrf($settingsPage), '_method' => 'PUT', 'name' => 'Synthetic Lawyer Account Updated',
        'email' => $lawyerEmail, 'current_password' => '', 'new_password' => '', 'new_password_confirmation' => '',
    ]);
    check($status === 303 && preg_match('~^Location: /lawyer/settings\r?$~mi', $headers) === 1, 'Valid lawyer account settings were not saved.');
    $accountData = $db->prepare('SELECT name, email FROM users WHERE id = ? AND role = ?');
    $accountData->execute([$lawyerUserId, 'lawyer']);
    $savedAccount = $accountData->fetch(PDO::FETCH_ASSOC);
    check($savedAccount !== false && $savedAccount['name'] === 'Synthetic Lawyer Account Updated'
        && $savedAccount['email'] === $lawyerEmail, 'Lawyer account settings were not persisted in MySQL.');
    [$status, , $settingsPage] = request($client, '/lawyer/settings');
    check($status === 200 && (str_contains($settingsPage, 'Your account settings have been saved.')
        || str_contains($settingsPage, 'Cilësimet e llogarisë u ruajtën.')), 'Lawyer account settings success message was missing.');
    [$status, , $profileAssistantResponse] = requestJson(
        $client,
        '/lawyer/profile-assistant/analyze',
        ['consent' => false],
        csrf($settingsPage),
    );
    check($status === 422, 'Profile assistant analysis did not require explicit consent.');
    [$status, , $profileAssistantResponse] = requestJson(
        $client,
        '/lawyer/profile-assistant/write',
        ['consent' => true, 'field' => 'unapproved_field', 'style' => 'modern'],
        csrf($settingsPage),
    );
    check($status === 422, 'Profile assistant accepted an unsupported writing field.');
    if (in_array('--profile-writing-live', $argv, true)) {
        [$status, , $profileAssistantResponse] = requestJson(
            $client,
            '/lawyer/profile-assistant/write',
            ['consent' => true, 'field' => 'summary', 'style' => 'formal', 'draft' => null],
            csrf($settingsPage),
        );
        $profileAssistantPayload = json_decode($profileAssistantResponse, true);
        check($status === 200 && is_array($profileAssistantPayload)
            && ($profileAssistantPayload['field'] ?? null) === 'summary'
            && is_string($profileAssistantPayload['text'] ?? null)
            && trim($profileAssistantPayload['text']) !== ''
            && mb_strlen($profileAssistantPayload['text'], 'UTF-8') <= 300,
            'Live profile-writing HTTP request returned an invalid response.');
    }
    $approvedProfileSummary = 'A synthetic lawyer introduction approved by the lawyer and saved for review.';
    [$status, , $profileAssistantResponse] = requestJson(
        $client,
        '/lawyer/profile-assistant/save',
        ['changes' => ['summary' => $approvedProfileSummary]],
        csrf($settingsPage),
        'PATCH',
    );
    $profileAssistantPayload = json_decode($profileAssistantResponse, true);
    check($status === 200 && is_array($profileAssistantPayload)
        && ($profileAssistantPayload['profile']['summary'] ?? null) === $approvedProfileSummary,
        'Lawyer-approved AI profile change was not saved.');
    $savedProfileFields = $db->prepare('SELECT summary, verification_status, verified_at FROM lawyers WHERE id = ? AND user_id = ?');
    $savedProfileFields->execute([$fixtureLawyerId, $lawyerUserId]);
    $savedProfileAssistantChanges = $savedProfileFields->fetch(PDO::FETCH_ASSOC);
    check($savedProfileAssistantChanges !== false
        && $savedProfileAssistantChanges['summary'] === $approvedProfileSummary
        && $savedProfileAssistantChanges['verification_status'] === 'pending'
        && $savedProfileAssistantChanges['verified_at'] === null,
        'Approved profile-assistant changes did not persist with renewed verification.');
    [$status, , $body] = request($client, '/lawyer/dashboard');
    check($status === 200 && str_contains($body, 'nav-wrap-lawyer'), 'Lawyer navigation missing.');
    [$status] = request($client, '/admin');
    check($status === 403, 'Lawyer accessed the administrator area.');
    [$status] = request($client, '/appointments');
    check($status === 403, 'Lawyer accessed the client appointment history.');
    [$status] = request($client, '/consultation-requests/'.$pendingId.'/cancel', [
        '_token' => csrf($settingsPage), '_method' => 'PATCH',
    ]);
    check($status === 403, 'Lawyer cancelled a client appointment through a direct POST request.');
    [$status] = request($client, '/admin/insights');
    check($status === 403, 'Lawyer accessed administrator AI insights.');
    [$status] = request($client, '/admin/reviews');
    check($status === 403, 'Lawyer accessed administrator review moderation.');
    [$status] = request($client, '/admin/contact-messages');
    check($status === 403, 'Lawyer accessed administrator contact messages.');
    [$status] = request($client, '/admin/reviews/1', [
        '_token' => csrf($settingsPage), '_method' => 'PATCH', 'is_visible' => '0',
    ]);
    check($status === 403, 'Lawyer modified a review through a direct POST request.');
    [$status] = request($client, '/admin/contact-messages/1', [
        '_token' => csrf($settingsPage), '_method' => 'PATCH', 'status' => 'closed',
    ]);
    check($status === 403, 'Lawyer modified a contact message through a direct POST request.');
    [$status] = request($client, '/admin/lawyers/'.$fixtureLawyerId.'/verification', [
        '_token' => csrf($body), '_method' => 'PATCH', 'verification_status' => 'approved',
    ]);
    check($status === 403, 'Lawyer changed a lawyer verification decision.');
    request($client, '/logout', ['_token' => csrf($body)]);
    [, , $body] = request($client, '/login/lawyer');
    [$status, $headers] = request($client, '/login', ['_token' => csrf($body), 'email' => $lawyerEmail, 'password' => $password, 'role' => 'lawyer']);
    check($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1, 'Lawyer login failed.');
    [$status] = request($client, '/lawyer/dashboard');
    check($status === 200, 'Lawyer login destination was unavailable.');
    [$status, $headers] = request($client, '/');
    check($status === 302 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1,
        'Authenticated lawyer homepage did not redirect to the lawyer dashboard.');
    [$status, , $publicProfile] = request($client, '/lawyers/'.$foreignSlug);
    check($status === 200 && str_contains($publicProfile, 'Synthetic biography'),
        'Lawyer could not view a public lawyer profile.');
    [$status, , $home] = request($client, '/');
    preg_match('/<meta name="csrf-token" content="([a-f0-9]{64})"/', $home, $csrfMatch);
    [$status] = requestJson($client, '/ai-assistant/reset', [], $csrfMatch[1] ?? '');
    check($status === 403, 'Lawyer accessed the client-facing legal chatbot.');
    [$status] = requestJson($client, '/admin/assistant/ask', ['question' => 'Show lawyers.'], $csrfMatch[1] ?? '');
    check($status === 403, 'Lawyer accessed the administrator assistant.');
    [$status, , $settingsPage] = request($client, '/lawyer/settings');
    $lawyerVersionQuery = $db->prepare('SELECT auth_version FROM users WHERE id = ?');
    $lawyerVersionQuery->execute([$lawyerUserId]);
    $lawyerAuthVersion = (int) $lawyerVersionQuery->fetchColumn();
    $lawyerRevocationSession = newHttpClient('127.0.0.6');
    [$status, , $secondLawyerLoginPage] = request($lawyerRevocationSession, '/login/lawyer');
    check($status === 200, 'Second synthetic lawyer login form was unavailable.');
    [$status, $headers] = request($lawyerRevocationSession, '/login', [
        '_token' => csrf($secondLawyerLoginPage), 'email' => $lawyerEmail, 'password' => $password, 'role' => 'lawyer',
    ]);
    check($status === 303 && preg_match('~^Location: /lawyer/dashboard\r?$~mi', $headers) === 1,
        'Second synthetic lawyer session could not authenticate.');
    [$status] = request($lawyerRevocationSession, '/lawyer/dashboard');
    check($status === 200, 'Second synthetic lawyer session was not active before password change.');
    $lawyerRememberExpires = time() + 3600;
    $lawyerRememberToken = bin2hex(random_bytes(32));
    $lawyerRememberCookie = $lawyerUserId.':'.$lawyerRememberExpires.':'.$lawyerRememberToken;
    $setRememberToken->execute([
        hash('sha256', $lawyerRememberExpires.':'.$lawyerRememberToken),
        $lawyerUserId,
    ]);
    [$status] = replayRememberCookie($lawyerRememberCookie, '/lawyer/dashboard');
    check($status === 200, 'Synthetic lawyer remember-me cookie was not valid before password change.');
    [$status, $headers] = request($client, '/lawyer/settings', [
        '_token' => csrf($settingsPage), '_method' => 'PUT',
        'name' => 'Synthetic Lawyer Account Updated', 'email' => $lawyerEmail,
        'current_password' => $password, 'new_password' => $updatedLawyerPassword,
        'new_password_confirmation' => $updatedLawyerPassword,
    ]);
    check($status === 303 && preg_match('~^Location: /lawyer/settings\r?$~mi', $headers) === 1, 'Valid lawyer password update failed.');
    $passwordQuery = $db->prepare('SELECT password, remember_token, auth_version FROM users WHERE id = ? AND role = ?');
    $passwordQuery->execute([$lawyerUserId, 'lawyer']);
    $savedLawyerAccount = $passwordQuery->fetch(PDO::FETCH_ASSOC);
    check($savedLawyerAccount !== false && password_verify($updatedLawyerPassword, $savedLawyerAccount['password']),
        'Updated lawyer password was not hashed and saved.');
    check((int) $savedLawyerAccount['auth_version'] === $lawyerAuthVersion + 1,
        'Lawyer password change did not increment the session version.');
    check($savedLawyerAccount['remember_token'] === null, 'Lawyer password change did not revoke the existing remember-me token.');
    [$status] = replayRememberCookie($lawyerRememberCookie, '/lawyer/dashboard');
    check($status === 302, 'A stolen lawyer remember-me cookie restored the account after password change.');
    [$status] = request($client, '/lawyer/settings');
    check($status === 200, 'The lawyer session that changed its password was not retained.');
    [$status] = request($lawyerRevocationSession, '/lawyer/dashboard');
    check($status === 302, 'A second active lawyer session remained authenticated after password change.');
    $body = $settingsPage;
    request($client, '/logout', ['_token' => csrf($body)]);

    $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
    $insert->execute(['Synthetic Administrator', $adminEmail, 'super_admin', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $adminUserId = (int) $db->lastInsertId();
    $reviewIdQuery = $db->prepare('SELECT id FROM lawyer_reviews WHERE consultation_request_id = ? AND user_id = ?');
    $reviewIdQuery->execute([$completedId, $clientId]);
    $syntheticReviewId = $reviewIdQuery->fetchColumn();
    check($syntheticReviewId !== false, 'Synthetic client review was unavailable for admin moderation tests.');
    $insertContact = $db->prepare('INSERT INTO contact_messages (name, email, subject, message, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, \'new\', NOW(), NOW())');
    $insertContact->execute([
        'Synthetic Contact Sender',
        'synthetic-contact-'.$fixtureSlug.'@example.invalid',
        'Synthetic contact workflow',
        'Synthetic contact message for administrator workflow testing.',
    ]);
    $testContactMessageId = (int) $db->lastInsertId();
    [, , $body] = request($client, '/admin/sign-in');
    [$status, $headers] = request($client, '/login', ['_token' => csrf($body), 'email' => $adminEmail, 'password' => $password, 'role' => 'administrator']);
    check($status === 303 && preg_match('~^Location: /admin\r?$~mi', $headers) === 1, 'Administrator login failed.');
    [$status, $headers] = request($client, '/');
    check($status === 302 && preg_match('~^Location: /admin\r?$~mi', $headers) === 1,
        'Authenticated administrator homepage did not redirect to the admin dashboard.');
    $analyticsToday = gmdate('Y-m-d');
    [$status, , $analyticsPage] = request($client, '/admin?from='.$analyticsToday.'&to='.$analyticsToday);
    check($status === 200 && str_contains($analyticsPage, 'admin-period-stat-grid')
        && str_contains($analyticsPage, 'name="from"') && str_contains($analyticsPage, $analyticsToday)
        && str_contains($analyticsPage, 'data-admin-insights')
        && str_contains($analyticsPage, 'data-admin-assistant')
        && str_contains($analyticsPage, '/admin/assistant/ask')
        && str_contains($analyticsPage, '/admin/assistant/confirm')
        && str_contains($analyticsPage, '/admin/assistant/discard'),
        'Period analytics, AI insights, and the administrator assistant were not rendered with the expected routes.');
    $assistantToken = csrf($analyticsPage);
    $restrictedAdminEmail = 'http-lawyers-only-'.$fixtureSlug.'@example.invalid';
    $restrictedDeniedLawyerEmail = 'http-lawyers-denied-'.$fixtureSlug.'@example.invalid';
    $restrictedPendingLawyerEmail = 'http-lawyers-pending-'.$fixtureSlug.'@example.invalid';
    $restrictedAdminPassword = 'Synthetic-Lawyers-Only-8195!';
    $insertRestrictedAdmin = $db->prepare('INSERT INTO users
        (name, email, role, password, is_active, admin_permissions, created_at, updated_at)
        VALUES (?, ?, \'admin\', ?, 1, ?, NOW(), NOW())');
    $insertRestrictedAdmin->execute([
        'Synthetic Lawyers-Only Admin',
        $restrictedAdminEmail,
        password_hash($restrictedAdminPassword, PASSWORD_BCRYPT, ['cost' => 12]),
        json_encode(['lawyers'], JSON_THROW_ON_ERROR),
    ]);
    $restrictedAdminUserId = (int) $db->lastInsertId();
    $restrictedAdminClient = newHttpClient('127.0.0.7');
    [$status, , $restrictedLoginPage] = request($restrictedAdminClient, '/admin/sign-in');
    check($status === 200, 'Lawyers-only administrator login form was unavailable.');
    [$status, $headers] = request($restrictedAdminClient, '/login', [
        '_token' => csrf($restrictedLoginPage), 'email' => $restrictedAdminEmail,
        'password' => $restrictedAdminPassword, 'role' => 'administrator',
    ]);
    check($status === 303 && preg_match('~^Location: /admin\r?$~mi', $headers) === 1,
        'Lawyers-only administrator could not authenticate.');
    [$status, , $restrictedLawyerPage] = request($restrictedAdminClient, '/admin/lawyers');
    check($status === 200, 'Lawyers-only administrator could not access lawyer management.');
    [$status] = request($restrictedAdminClient, '/admin/verifications');
    check($status === 403, 'Lawyers-only administrator accessed verification management.');
    $restrictedSpecialization = $db->query('SELECT name FROM specializations ORDER BY name LIMIT 1')->fetchColumn();
    check(is_string($restrictedSpecialization), 'No specialization is configured for the restricted lawyer test.');
    $restrictedLawyerForm = [
        '_token' => csrf($restrictedLawyerPage), 'name' => 'Synthetic Restricted Lawyer',
        'email' => $restrictedDeniedLawyerEmail, 'city' => 'Synthetic City',
        'password' => $restrictedAdminPassword, 'password_confirmation' => $restrictedAdminPassword,
        'title' => 'Synthetic Counsel', 'specialization' => $restrictedSpecialization,
        'years_experience' => '5', 'languages' => 'Albanian, English',
        'summary' => 'Synthetic restricted profile summary.',
        'biography' => 'Synthetic restricted profile biography.',
        'verification_status' => 'approved', 'account_status' => 'active',
    ];
    [$status] = request($restrictedAdminClient, '/admin/lawyers', $restrictedLawyerForm);
    $deniedLawyerQuery = $db->prepare('SELECT l.id, l.verification_status, l.verified_at
        FROM lawyers l JOIN users u ON u.id = l.user_id WHERE u.email = ?');
    $deniedLawyerQuery->execute([$restrictedDeniedLawyerEmail]);
    $deniedLawyerRow = $deniedLawyerQuery->fetch(PDO::FETCH_ASSOC);
    $deniedUserCount = $db->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $deniedUserCount->execute([$restrictedDeniedLawyerEmail]);
    check($status === 403 && $deniedLawyerRow === false && (int) $deniedUserCount->fetchColumn() === 0,
        'Lawyers-only administrator created an approved profile without verification permission.');
    $restrictedLawyerForm['name'] = 'Synthetic Restricted Pending Lawyer';
    $restrictedLawyerForm['email'] = $restrictedPendingLawyerEmail;
    $restrictedLawyerForm['verification_status'] = 'pending';
    [$status] = request($restrictedAdminClient, '/admin/lawyers', $restrictedLawyerForm);
    check($status === 303, 'Lawyers-only administrator could not create a pending lawyer profile.');
    $pendingLawyerQuery = $db->prepare('SELECT l.id, l.verification_status, l.verified_at
        FROM lawyers l JOIN users u ON u.id = l.user_id WHERE u.email = ?');
    $pendingLawyerQuery->execute([$restrictedPendingLawyerEmail]);
    $pendingLawyerRow = $pendingLawyerQuery->fetch(PDO::FETCH_ASSOC);
    check($pendingLawyerRow !== false && $pendingLawyerRow['verification_status'] === 'pending'
        && $pendingLawyerRow['verified_at'] === null,
        'Lawyers-only administrator created a pending profile with an approval timestamp.');
    $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key IN (?, ?, ?)');
    $delete->execute([
        hash('sha256', 'admin-assistant:'.$adminUserId.':ask'),
        hash('sha256', 'admin-assistant:'.$adminUserId.':confirm'),
        hash('sha256', 'admin-assistant:'.$adminUserId.':discard'),
    ]);
    [$status] = requestJson($client, '/admin/assistant/ask', ['question' => 'Show lawyers.'], 'invalid');
    check($status === 419, 'Admin assistant ask accepted an invalid CSRF token.');
    [$status] = requestJson($client, '/admin/assistant/confirm', ['token' => str_repeat('a', 48)], 'invalid');
    check($status === 419, 'Admin assistant confirm accepted an invalid CSRF token.');
    [$status] = requestJson($client, '/admin/assistant/discard', ['all' => true], 'invalid');
    check($status === 419, 'Admin assistant discard accepted an invalid CSRF token.');
    [$status] = requestJson($client, '/admin/assistant/ask', ['question' => 'Hi'], $assistantToken);
    check($status === 422, 'Admin assistant accepted a too-short question.');
    [$status] = requestJson($client, '/admin/assistant/confirm', ['token' => 'invalid'], $assistantToken);
    check($status === 422, 'Admin assistant accepted a malformed confirmation token.');
    [$status, , $discardBody] = requestJson($client, '/admin/assistant/discard', ['all' => true], $assistantToken);
    $discardPayload = json_decode($discardBody, true);
    check($status === 200 && is_array($discardPayload) && ($discardPayload['discarded'] ?? false) === true,
        'Admin assistant could not clear pending confirmations.');
    [$status] = requestJson($client, '/admin/assistant/confirm', ['token' => str_repeat('a', 48)], $assistantToken);
    check($status === 410, 'Admin assistant accepted a nonexistent or expired confirmation.');
    [$status] = request($client, '/admin/insights?from=not-a-date&to='.$analyticsToday);
    check($status === 422, 'Invalid dates were accepted by the AI insights endpoint.');
    [$status, , $invalidCsrfBody] = requestJson($client, '/admin/insights/chat', [
        'question' => 'How many lawyer registrations?',
        'from' => $analyticsToday,
        'to' => $analyticsToday,
    ], 'invalid');
    check($status === 419, 'Admin analytics chat rejected the invalid CSRF token with HTTP '.$status.': '.substr(strip_tags($invalidCsrfBody), 0, 160));
    [$status] = requestJson($client, '/admin/insights/chat', [
        'question' => 'Hi',
        'from' => $analyticsToday,
        'to' => $analyticsToday,
    ], csrf($analyticsPage));
    check($status === 422, 'Admin analytics chat accepted a too-short question.');
    [$status] = requestJson($client, '/admin/insights/chat', [
        'question' => 'How many lawyers registered?',
        'from' => 'invalid',
        'to' => $analyticsToday,
    ], csrf($analyticsPage));
    check($status === 422, 'Admin analytics chat accepted an invalid date range.');
    [$status] = request($client, '/admin?from=not-a-date&to='.$analyticsToday);
    check($status === 422, 'Invalid analytics dates were accepted.');
    [$status] = request($client, '/admin?from=2020-01-01&to='.$analyticsToday);
    check($status === 422, 'Analytics date ranges longer than 366 days were accepted.');
    [$status, $analyticsExportHeaders, $analyticsCsv] = request($client, '/admin/reports/insights.csv?from='.$analyticsToday.'&to='.$analyticsToday);
    check($status === 200 && str_contains($analyticsExportHeaders, 'Content-Type: text/csv')
        && str_contains($analyticsCsv, 'Lawyer accounts') && str_contains($analyticsCsv, 'Booking requests selected period'),
        'Filtered analytics CSV was not generated from the selected period.');
    foreach (['lawyers', 'clients', 'appointments', 'verifications', 'registrations', 'suspensions'] as $reportType) {
        [$status, $reportHeaders, $reportCsv] = request($client, '/admin/reports/export/'.$reportType);
        check($status === 200 && str_contains($reportHeaders, 'Content-Type: text/csv')
            && str_contains($reportHeaders, 'Content-Disposition: attachment;')
            && str_starts_with($reportCsv, "\xEF\xBB\xBF"),
            'Administrator CSV export failed: '.$reportType);
    }
    foreach ([
        '/admin' => 'admin-stat-grid',
        '/admin/lawyers?q=Synthetic' => 'Synthetic Profile',
        '/admin/lawyers?status=active' => 'admin-table',
        '/admin/clients?q=Synthetic' => 'admin-table',
        '/admin/appointments?q=Synthetic&status=completed' => 'admin-table',
        '/admin/reviews' => 'admin-table',
        '/admin/contact-messages' => 'admin-table',
        '/admin/verifications' => 'admin-table',
        '/admin/specializations' => 'admin-table',
        '/admin/administrators' => 'admin-table',
        '/admin/activity' => 'admin-table',
        '/admin/notifications' => 'admin-table',
    ] as $adminPath => $expectedContent) {
        [$status, , $adminPage] = request($client, $adminPath);
        check($status === 200 && str_contains($adminPage, $expectedContent), 'Administrator page failed: '.$adminPath);
    }
    [$status, , $reviewAdminPage] = request($client, '/admin/reviews?q=Synthetic');
    check($status === 200 && str_contains($reviewAdminPage, 'Synthetic review'), 'Administrator review records were not rendered.');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => 'invalid', '_method' => 'PATCH', 'is_visible' => '0',
    ]);
    check($status === 419, 'Review moderation accepted an invalid CSRF token.');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => csrf($reviewAdminPage), '_method' => 'PATCH', 'is_visible' => '2',
    ]);
    check($status === 422, 'Review moderation accepted an invalid visibility value.');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => csrf($reviewAdminPage), '_method' => 'PATCH', 'is_visible' => '0',
    ]);
    check($status === 303, 'Administrator could not hide a review.');
    $reviewVisibility = $db->prepare('SELECT is_visible FROM lawyer_reviews WHERE id = ?');
    $reviewVisibility->execute([$syntheticReviewId]);
    check((int) $reviewVisibility->fetchColumn() === 0, 'Review visibility change was not persisted.');
    $db->prepare("UPDATE lawyers SET verification_status = 'approved', verified_at = NOW() WHERE id = ?")
        ->execute([$fixtureLawyerId]);
    [$status, , $publicProfile] = request($clientForAvailability, '/lawyers/'.$fixtureSlug);
    check($status === 200 && ! str_contains($publicProfile, 'Synthetic review'),
        'A hidden review remained public (HTTP '.$status.'): '.substr(strip_tags($publicProfile), 0, 500));
    $db->prepare("UPDATE lawyers SET verification_status = 'pending', verified_at = NULL WHERE id = ?")
        ->execute([$fixtureLawyerId]);
    [$status, , $reviewAdminPage] = request($client, '/admin/reviews?status=hidden');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => csrf($reviewAdminPage), '_method' => 'PATCH', 'is_visible' => '1',
    ]);
    check($status === 303, 'Administrator could not restore a hidden review.');
    $reviewVisibility->execute([$syntheticReviewId]);
    check((int) $reviewVisibility->fetchColumn() === 1, 'Review visibility restoration was not persisted.');
    [$status, , $reviewAdminPage] = request($client, '/admin/reviews');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => csrf($reviewAdminPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not delete a review.');
    $reviewVisibility->execute([$syntheticReviewId]);
    check($reviewVisibility->fetchColumn() === false, 'Administrator review deletion was not persisted.');

    [$status, , $contactAdminPage] = request($client, '/admin/contact-messages?q='.rawurlencode('Synthetic contact workflow'));
    check($status === 200 && str_contains($contactAdminPage, 'Synthetic contact workflow')
        && str_contains($contactAdminPage, 'Synthetic contact message for administrator workflow testing.'),
        'Administrator contact message records were not rendered.');
    [$status] = request($client, '/admin/contact-messages/'.$testContactMessageId, [
        '_token' => 'invalid', '_method' => 'PATCH', 'status' => 'read',
    ]);
    check($status === 419, 'Contact message management accepted an invalid CSRF token.');
    [$status] = request($client, '/admin/contact-messages/'.$testContactMessageId, [
        '_token' => csrf($contactAdminPage), '_method' => 'PATCH', 'status' => 'invalid',
    ]);
    check($status === 422, 'Contact message management accepted an invalid status.');
    [$status] = request($client, '/admin/contact-messages/'.$testContactMessageId, [
        '_token' => csrf($contactAdminPage), '_method' => 'PATCH', 'status' => 'closed',
    ]);
    check($status === 303, 'Administrator could not update a contact message status.');
    $contactStatus = $db->prepare('SELECT status FROM contact_messages WHERE id = ?');
    $contactStatus->execute([$testContactMessageId]);
    check($contactStatus->fetchColumn() === 'closed', 'Contact message status was not persisted.');
    [$status, , $contactAdminPage] = request($client, '/admin/contact-messages');
    [$status] = request($client, '/admin/contact-messages/'.$testContactMessageId, [
        '_token' => csrf($contactAdminPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not delete a contact message.');
    $contactStatus->execute([$testContactMessageId]);
    check($contactStatus->fetchColumn() === false, 'Contact message deletion was not persisted.');
    [$status, , $notificationPage] = request($client, '/admin/notifications');
    check($status === 200, 'Administrator notifications page was unavailable.');
    $insertNotification = $db->prepare('INSERT INTO admin_notifications
        (recipient_id, type, title, body, subject_type, subject_id, read_at, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, NULL, NOW(), NOW())');
    $insertNotification->execute([$adminUserId, 'test', 'Synthetic read notification', 'Notification action test.', 'SyntheticTest', 1]);
    $testNotificationIds[] = (int) $db->lastInsertId();
    [$status, $headers] = request($client, '/admin/notifications/'.$testNotificationIds[0].'/read', [
        '_token' => csrf($notificationPage), '_method' => 'PATCH',
    ]);
    check($status === 303 && str_contains($headers, '/admin/notifications'), 'Administrator could not mark a notification as read.');
    $readNotification = $db->prepare('SELECT read_at FROM admin_notifications WHERE id = ? AND recipient_id = ?');
    $readNotification->execute([$testNotificationIds[0], $adminUserId]);
    check($readNotification->fetchColumn() !== null, 'Read notification state was not persisted.');

    check($otherUserId !== null, 'Synthetic second user was not available for notification ownership testing.');
    $insertNotification->execute([$otherUserId, 'test', 'Synthetic foreign notification', 'Ownership test.', 'SyntheticTest', 2]);
    $foreignNotificationId = (int) $db->lastInsertId();
    $testNotificationIds[] = $foreignNotificationId;
    [$status] = request($client, '/admin/notifications/'.$foreignNotificationId.'/read', [
        '_token' => csrf($notificationPage), '_method' => 'PATCH',
    ]);
    check($status === 404, 'Administrator modified a notification belonging to another user.');

    $insertNotification->execute([$adminUserId, 'test', 'Synthetic unread notification A', 'Read-all test.', 'SyntheticTest', 3]);
    $testNotificationIds[] = (int) $db->lastInsertId();
    $insertNotification->execute([$adminUserId, 'test', 'Synthetic unread notification B', 'Read-all test.', 'SyntheticTest', 4]);
    $testNotificationIds[] = (int) $db->lastInsertId();
    [$status, $headers] = request($client, '/admin/notifications/read-all', ['_token' => csrf($notificationPage)]);
    check($status === 303 && str_contains($headers, '/admin/notifications'), 'Administrator could not mark all notifications as read.');
    foreach (array_slice($testNotificationIds, 2) as $notificationId) {
        $readNotification->execute([$notificationId, $adminUserId]);
        check($readNotification->fetchColumn() !== null, 'Read-all state was not persisted.');
    }
    [$status, , $specializationPage] = request($client, '/admin/specializations');
    $syntheticSpecialization = 'Synthetic Specialty '.$fixtureSlug;
    [$status, $headers] = request($client, '/admin/specializations', [
        '_token' => csrf($specializationPage), 'name' => $syntheticSpecialization, 'description' => 'Synthetic specialization CRUD test.',
    ]);
    check($status === 303 && str_contains($headers, '/admin/specializations'), 'Administrator could not create a specialization.');
    $specializationIdQuery = $db->prepare('SELECT id FROM specializations WHERE name = ?');
    $specializationIdQuery->execute([$syntheticSpecialization]);
    $adminCreatedSpecializationId = $specializationIdQuery->fetchColumn();
    check($adminCreatedSpecializationId !== false, 'Specialization creation was not persisted.');
    [$status, , $specializationPage] = request($client, '/admin/specializations');
    [$status] = request($client, '/admin/specializations/'.$adminCreatedSpecializationId, [
        '_token' => csrf($specializationPage), '_method' => 'PUT',
        'name' => $syntheticSpecialization.' Updated', 'description' => 'Updated synthetic specialization.',
    ]);
    check($status === 303, 'Administrator could not update a specialization.');
    $renamedSpecialization = $db->prepare('SELECT name, description FROM specializations WHERE id = ?');
    $renamedSpecialization->execute([$adminCreatedSpecializationId]);
    $renamedSpecializationRow = $renamedSpecialization->fetch(PDO::FETCH_ASSOC);
    check($renamedSpecializationRow !== false && $renamedSpecializationRow['name'] === $syntheticSpecialization.' Updated',
        'Specialization update was not persisted.');
    [$status] = request($client, '/admin/specializations/'.$adminCreatedSpecializationId, [
        '_token' => csrf($specializationPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not delete an unused specialization.');
    $specializationIdQuery->execute([$syntheticSpecialization.' Updated']);
    check($specializationIdQuery->fetchColumn() === false, 'Unused specialization was not deleted.');
    [$status, , $administratorPage] = request($client, '/admin/administrators');
    $adminCreatedStaffEmail = 'admin-created-staff-'.$fixtureSlug.'@example.invalid';
    [$status, $headers] = request($client, '/admin/administrators', [
        '_token' => csrf($administratorPage), 'name' => 'Synthetic Managed Administrator', 'email' => $adminCreatedStaffEmail,
        'role' => 'admin', 'password' => 'Synthetic-Staff-Password-8195!',
        'password_confirmation' => 'Synthetic-Staff-Password-8195!', 'admin_permissions' => ['clients', 'reports'],
    ]);
    check($status === 303 && str_contains($headers, '/admin/administrators'), 'Super administrator could not create a staff account.');
    $staffIdQuery = $db->prepare('SELECT id, role, admin_permissions FROM users WHERE email = ?');
    $staffIdQuery->execute([$adminCreatedStaffEmail]);
    $staffRow = $staffIdQuery->fetch(PDO::FETCH_ASSOC);
    check($staffRow !== false && $staffRow['role'] === 'admin'
        && json_decode($staffRow['admin_permissions'], true, 512, JSON_THROW_ON_ERROR) === ['clients', 'reports'],
        'Staff role and permissions were not persisted.');
    $adminCreatedStaffId = (int) $staffRow['id'];
    [$status, , $administratorPage] = request($client, '/admin/administrators');
    [$status] = request($client, '/admin/administrators/'.$adminCreatedStaffId, [
        '_token' => csrf($administratorPage), '_method' => 'PUT', 'name' => 'Synthetic Managed Moderator',
        'email' => $adminCreatedStaffEmail, 'role' => 'moderator', 'is_active' => '1',
    ]);
    check($status === 303, 'Super administrator could not update staff role permissions.');
    $staffIdQuery->execute([$adminCreatedStaffEmail]);
    $staffRow = $staffIdQuery->fetch(PDO::FETCH_ASSOC);
    check($staffRow !== false && $staffRow['role'] === 'moderator' && json_decode($staffRow['admin_permissions'], true, 512, JSON_THROW_ON_ERROR) === [],
        'Moderator role did not correctly clear custom permissions.');
    [$status] = request($client, '/admin/administrators/'.$adminCreatedStaffId.'/status', [
        '_token' => csrf($administratorPage), '_method' => 'PATCH',
    ]);
    check($status === 303, 'Super administrator could not toggle staff account access.');
    $staffActive = $db->prepare('SELECT is_active FROM users WHERE id = ?');
    $staffActive->execute([$adminCreatedStaffId]);
    check((int) $staffActive->fetchColumn() === 0, 'Staff status toggle was not persisted.');
    [$status, , $lawyerAdminPage] = request($client, '/admin/lawyers');
    check($status === 200 && str_contains($lawyerAdminPage, 'password_confirmation'), 'Lawyer creation form was not rendered.');
    $specialization = $db->query('SELECT name FROM specializations ORDER BY name LIMIT 1')->fetchColumn();
    check(is_string($specialization), 'No specialization is configured for the lawyer CRUD test.');
    $adminCreatedLawyerEmail = 'admin-created-lawyer-'.$fixtureSlug.'@example.invalid';
    $adminCreatedLawyerPassword = 'Synthetic-Admin-Lawyer-8195!';
    [$status, $headers] = request($client, '/admin/lawyers', [
        '_token' => csrf($lawyerAdminPage), 'name' => 'Synthetic Admin Lawyer', 'email' => $adminCreatedLawyerEmail,
        'phone' => '0000000002', 'city' => 'Synthetic City', 'title' => 'Synthetic Counsel',
        'specialization' => $specialization, 'years_experience' => '5', 'languages' => 'Albanian, English',
        'summary' => 'Synthetic lawyer profile summary.', 'biography' => 'Synthetic lawyer biography for CRUD testing.',
        'qualifications' => 'Synthetic qualification', 'education' => 'Synthetic university',
        'consultation_fee' => '100', 'verification_status' => 'pending', 'account_status' => 'active',
        'password' => $adminCreatedLawyerPassword,
        'password_confirmation' => $adminCreatedLawyerPassword,
    ]);
    check($status === 303 && str_contains($headers, '/admin/lawyers'), 'Administrator could not create a lawyer profile.');
    $createdLawyer = $db->prepare('SELECT l.id, l.verification_status, u.password FROM lawyers l JOIN users u ON u.id = l.user_id WHERE u.email = ?');
    $createdLawyer->execute([$adminCreatedLawyerEmail]);
    $createdLawyerRow = $createdLawyer->fetch(PDO::FETCH_ASSOC);
    check($createdLawyerRow !== false && $createdLawyerRow['verification_status'] === 'pending'
        && password_verify($adminCreatedLawyerPassword, $createdLawyerRow['password']), 'Admin-created lawyer profile was not saved safely for verification.');
    $adminCreatedLawyerId = (int) $createdLawyerRow['id'];
    [$status, , $lawyerAdminPage] = request($client, '/admin/lawyers?q='.rawurlencode($adminCreatedLawyerEmail));
    check($status === 200 && str_contains($lawyerAdminPage, 'Synthetic Admin Lawyer'), 'Admin-created lawyer profile was not displayed.');
    [$status] = request($client, '/admin/lawyers/'.$adminCreatedLawyerId, [
        '_token' => csrf($lawyerAdminPage), '_method' => 'PUT', 'name' => 'Synthetic Admin Lawyer Updated',
        'email' => $adminCreatedLawyerEmail, 'phone' => '0000000003', 'city' => 'Updated City',
        'title' => 'Updated Counsel', 'specialization' => $specialization, 'years_experience' => '6',
        'languages' => 'Albanian', 'summary' => 'Updated synthetic profile summary.',
        'biography' => 'Updated synthetic biography for CRUD testing.', 'qualifications' => '',
        'education' => '', 'consultation_fee' => '', 'account_status' => 'active', 'is_featured' => '1',
    ]);
    check($status === 303, 'Administrator could not update a lawyer profile.');
    $updatedLawyer = $db->prepare('SELECT name, city, years_experience, is_featured FROM lawyers WHERE id = ?');
    $updatedLawyer->execute([$adminCreatedLawyerId]);
    $updatedLawyerRow = $updatedLawyer->fetch(PDO::FETCH_ASSOC);
    check($updatedLawyerRow !== false && $updatedLawyerRow['name'] === 'Synthetic Admin Lawyer Updated'
        && $updatedLawyerRow['city'] === 'Updated City' && (int) $updatedLawyerRow['years_experience'] === 6
        && (int) $updatedLawyerRow['is_featured'] === 1, 'Lawyer profile update was not persisted.');
    [$status] = request($client, '/admin/lawyers/'.$adminCreatedLawyerId, [
        '_token' => csrf($lawyerAdminPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not deactivate a lawyer profile.');
    $deletedLawyer = $db->prepare('SELECT l.deleted_at, u.deleted_at AS user_deleted_at
        FROM lawyers l LEFT JOIN users u ON u.id = l.user_id WHERE l.id = ?');
    $deletedLawyer->execute([$adminCreatedLawyerId]);
    $deletedLawyerRow = $deletedLawyer->fetch(PDO::FETCH_ASSOC);
    check($deletedLawyerRow !== false && $deletedLawyerRow['deleted_at'] !== null
        && $deletedLawyerRow['user_deleted_at'] !== null, 'Lawyer deactivation did not soft-delete the profile and linked sign-in account.');
    [$status, , $clientAdminPage] = request($client, '/admin/clients');
    check($status === 200 && str_contains($clientAdminPage, 'action="/admin/clients"') && str_contains($clientAdminPage, 'password_confirmation'),
        'Client creation form was not rendered.');
    [$status] = request($client, '/admin/clients', [
        '_token' => 'invalid', 'name' => 'Synthetic Managed Client', 'email' => 'admin-created-'.$fixtureSlug.'@example.invalid',
        'password' => 'Synthetic-Admin-Password-8195!', 'password_confirmation' => 'Synthetic-Admin-Password-8195!',
    ]);
    check($status === 419, 'Client creation accepted an invalid CSRF token.');
    $managedClientEmail = 'admin-created-'.$fixtureSlug.'@example.invalid';
    $managedClientPassword = 'Synthetic-Admin-Password-8195!';
    [$status, $headers] = request($client, '/admin/clients', [
        '_token' => csrf($clientAdminPage), 'name' => 'Synthetic Managed Client', 'email' => $managedClientEmail,
        'phone' => '0000000000', 'city' => 'Synthetic City', 'password' => $managedClientPassword,
        'password_confirmation' => $managedClientPassword,
    ]);
    check($status === 303 && str_contains($headers, '/admin/clients'), 'Administrator could not create a client account.');
    $managedClient = $db->prepare('SELECT id, password FROM users WHERE email = ? AND role = \'client\'');
    $managedClient->execute([$managedClientEmail]);
    $managedClientRow = $managedClient->fetch(PDO::FETCH_ASSOC);
    check($managedClientRow !== false && password_verify($managedClientPassword, $managedClientRow['password']), 'Admin-created client credentials were not safely persisted.');
    $adminCreatedClientId = (int) $managedClientRow['id'];
    [$status, , $clientAdminPage] = request($client, '/admin/clients?q='.rawurlencode($managedClientEmail));
    check($status === 200 && str_contains($clientAdminPage, 'Synthetic Managed Client'), 'Admin-created client was not shown in the client list.');
    [$status, $headers] = request($client, '/admin/clients/'.$adminCreatedClientId, [
        '_token' => csrf($clientAdminPage), '_method' => 'PUT', 'name' => 'Synthetic Managed Client Updated',
        'email' => $managedClientEmail, 'phone' => '0000000001', 'city' => 'Updated City', 'is_active' => '0',
    ]);
    check($status === 303 && str_contains($headers, '/admin/clients'), 'Administrator could not update a client account.');
    $managedClientCheck = $db->prepare('SELECT name, city, is_active FROM users WHERE id = ?');
    $managedClientCheck->execute([$adminCreatedClientId]);
    $managedClientUpdated = $managedClientCheck->fetch(PDO::FETCH_ASSOC);
    check($managedClientUpdated !== false && $managedClientUpdated['name'] === 'Synthetic Managed Client Updated'
        && $managedClientUpdated['city'] === 'Updated City' && (int) $managedClientUpdated['is_active'] === 0,
        'Client account update was not persisted.');
    $adminUpdateAudit = $db->prepare('SELECT COUNT(*) FROM admin_audit_logs WHERE admin_id = ? AND subject_id = ? AND action IN (\'client_created\', \'client_updated\')');
    $adminUpdateAudit->execute([$adminUserId, $adminCreatedClientId]);
    check((int) $adminUpdateAudit->fetchColumn() === 2, 'Client create/update actions were not audited.');
    [$status, $headers] = request($client, '/admin/appointments/'.$pendingId, [
        '_token' => csrf($clientAdminPage), '_method' => 'PATCH', 'status' => 'accepted',
        'appointment_at' => (new DateTimeImmutable('+2 hours'))->format('Y-m-d\TH:i'),
    ]);
    check($status === 303 && str_contains($headers, '/admin/appointments'), 'Administrator could not update an appointment.');
    $appointmentStatus = $db->prepare('SELECT status, appointment_at FROM consultation_requests WHERE id = ?');
    $appointmentStatus->execute([$pendingId]);
    $updatedAppointment = $appointmentStatus->fetch(PDO::FETCH_ASSOC);
    check($updatedAppointment !== false && $updatedAppointment['status'] === 'accepted'
        && $updatedAppointment['appointment_at'] !== null, 'Appointment update was not persisted.');
    [$status] = request($client, '/admin/appointments/'.$pendingId, [
        '_token' => csrf($clientAdminPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not archive an appointment.');
    $archivedAppointment = $db->prepare('SELECT deleted_at FROM consultation_requests WHERE id = ?');
    $archivedAppointment->execute([$pendingId]);
    check($archivedAppointment->fetchColumn() !== null, 'Appointment archive did not soft-delete the record.');
    [$status] = request($client, '/admin/clients/'.$adminCreatedClientId, [
        '_token' => csrf($clientAdminPage), '_method' => 'DELETE',
    ]);
    check($status === 303, 'Administrator could not deactivate a client account.');
    $deletedClient = $db->prepare('SELECT deleted_at, is_active FROM users WHERE id = ?');
    $deletedClient->execute([$adminCreatedClientId]);
    $deletedClientRow = $deletedClient->fetch(PDO::FETCH_ASSOC);
    check($deletedClientRow !== false && $deletedClientRow['deleted_at'] !== null && (int) $deletedClientRow['is_active'] === 0,
        'Client deactivation did not preserve the account as a soft-deleted record.');
    [$status, , $verificationPage] = request($client, '/admin/verifications');
    check($status === 200 && str_contains($verificationPage, 'Synthetic Profile Updated')
        && str_contains($verificationPage, 'verification_notes'), 'Administrator verification form did not show the pending synthetic profile.');
    $credentialDirectory = dirname(__DIR__, 2).'/storage/private/lawyer-credentials';
    $credentialDirectoryCreated = ! is_dir($credentialDirectory);
    $credentialUploadSourcePath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'counsel-admin-credential-'.bin2hex(random_bytes(8)).'.pdf';
    $credentialBytes = "%PDF-1.4\nsynthetic test document\n%%EOF\n";
    check(file_put_contents($credentialUploadSourcePath, $credentialBytes) === strlen($credentialBytes), 'Could not create the temporary credential upload.');
    check(str_contains($verificationPage, '/admin/lawyers/'.$fixtureLawyerId.'/credentials'),
        'Administrator verification page did not expose the credential upload form.');
    [$status, $headers] = request($client, '/admin/lawyers/'.$fixtureLawyerId.'/credentials', [
        '_token' => csrf($verificationPage),
        'credential' => new CURLFile($credentialUploadSourcePath, 'application/pdf', 'Synthetic credential.pdf'),
    ]);
    check($status === 303 && preg_match('~^Location: /admin/verifications\r?$~mi', $headers) === 1,
        'Administrator credential upload did not redirect to verifications.');
    $uploadedDocument = $db->prepare('SELECT id, file_path, original_name FROM lawyer_documents
        WHERE lawyer_id = ? AND uploaded_by = ? AND original_name = ? ORDER BY id DESC LIMIT 1');
    $uploadedDocument->execute([$fixtureLawyerId, $adminUserId, 'Synthetic credential.pdf']);
    $documentRow = $uploadedDocument->fetch(PDO::FETCH_ASSOC);
    check($documentRow !== false
        && preg_match('~\Alawyer-credentials/[a-f0-9]{32}\.pdf\z~', (string) $documentRow['file_path']) === 1,
        'Administrator credential upload was not saved to private storage.');
    $credentialDocumentId = (int) $documentRow['id'];
    $credentialTestPath = dirname(__DIR__, 2).'/storage/private/'.str_replace('/', DIRECTORY_SEPARATOR, $documentRow['file_path']);
    check(is_file($credentialTestPath) && file_get_contents($credentialTestPath) === $credentialBytes,
        'Administrator credential bytes were not persisted in private storage.');
    [$status, , $verificationPage] = request($client, '/admin/verifications');
    check($status === 200 && str_contains($verificationPage, 'Synthetic credential.pdf'), 'Administrator credential link was not displayed.');
    [$status, $credentialHeaders, $downloadedCredential] = request($client, '/admin/lawyers/'.$fixtureLawyerId.'/credentials/'.$credentialDocumentId);
    check($status === 200 && str_contains($credentialHeaders, 'Content-Type: application/pdf')
        && $downloadedCredential === $credentialBytes, 'Administrator credential download did not return the private document.');
    $credentialAudit = $db->prepare('SELECT COUNT(*) FROM admin_audit_logs
        WHERE admin_id = ? AND action = ? AND subject_type = ? AND subject_id = ?');
    $credentialAudit->execute([$adminUserId, 'lawyer_credential_uploaded', 'App\\Models\\LawyerDocument', $credentialDocumentId]);
    check((int) $credentialAudit->fetchColumn() === 1, 'Administrator credential upload was not audited.');
    $verificationUrl = '/admin/lawyers/'.$fixtureLawyerId.'/verification';
    [$status] = request($client, $verificationUrl, [
        '_token' => 'invalid', '_method' => 'PATCH', 'verification_status' => 'approved',
    ]);
    check($status === 419, 'Invalid CSRF token was accepted for a lawyer verification decision.');
    [$status] = request($client, $verificationUrl, [
        '_token' => csrf($verificationPage), '_method' => 'PATCH', 'verification_status' => 'invalid',
    ]);
    check($status === 422, 'Invalid lawyer verification status was accepted.');
    [$status, $headers] = request($client, $verificationUrl, [
        '_token' => csrf($verificationPage), '_method' => 'PATCH', 'verification_status' => 'approved',
        'verification_notes' => 'Synthetic verification approval.',
    ]);
    check($status === 303 && preg_match('~^Location: /admin/verifications\r?$~mi', $headers) === 1, 'Valid lawyer verification decision did not redirect.');
    $verification = $db->prepare('SELECT verification_status, verification_notes, verified_at FROM lawyers WHERE id = ? AND user_id = ?');
    $verification->execute([$fixtureLawyerId, $lawyerUserId]);
    $verifiedProfile = $verification->fetch(PDO::FETCH_ASSOC);
    check($verifiedProfile !== false && $verifiedProfile['verification_status'] === 'approved'
        && $verifiedProfile['verification_notes'] === 'Synthetic verification approval.'
        && $verifiedProfile['verified_at'] !== null, 'Lawyer verification decision was not persisted correctly.');
    $auditCheck = $db->prepare('SELECT COUNT(*) FROM admin_audit_logs WHERE admin_id = ? AND action = ? AND subject_type = ? AND subject_id = ?');
    $auditCheck->execute([$adminUserId, 'lawyer_verification_approved', 'App\\Models\\Lawyer', $fixtureLawyerId]);
    check((int) $auditCheck->fetchColumn() === 1, 'Lawyer verification decision was not audited.');
    $notificationCheck = $db->prepare('SELECT COUNT(*) FROM admin_notifications WHERE subject_type = ? AND subject_id = ? AND title = ?');
    $notificationCheck->execute(['App\\Models\\Lawyer', $fixtureLawyerId, 'Lawyer verification updated']);
    check((int) $notificationCheck->fetchColumn() > 0, 'Lawyer verification decision did not notify administrators.');
    [$status, , $verificationPage] = request($client, '/admin/verifications');
    check($status === 200 && (str_contains($verificationPage, 'Verification decision saved.')
            || str_contains($verificationPage, 'Vendimi i verifikimit u ruajt.'))
        && ! str_contains($verificationPage, 'Synthetic Profile Updated'), 'Approved profile remained in the pending verification queue or its success message was missing.');
    [$status] = request($client, '/dashboard');
    check($status === 403, 'Administrator accessed the client dashboard.');
    [$status] = request($client, '/appointments');
    check($status === 403, 'Administrator accessed the client appointment history.');
    [$status] = request($client, '/consultation-requests/'.$completedId.'/messages');
    check($status === 403, 'Administrator accessed a private conversation.');
    [, , $body] = request($client, '/admin');
    [$status] = request($client, '/logout', ['_token' => csrf($body)]);
    check($status === 303, 'Administrator logout failed.');

    $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
    $insert->execute(['Synthetic Moderator', $moderatorEmail, 'moderator', password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
    $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?');
    $delete->execute([hash('sha256', 'auth:127.0.0.2')]);
    [, , $body] = request($client, '/admin/sign-in');
    [$status] = request($client, '/login', ['_token' => csrf($body), 'email' => $moderatorEmail, 'password' => $password, 'role' => 'administrator']);
    check($status === 303, 'Moderator login failed.');
    [$status] = request($client, '/admin');
    check($status === 200, 'Moderator could not access the dashboard.');
    [$status] = request($client, '/admin/verifications');
    check($status === 200, 'Moderator could not access verifications.');
    [$status] = request($client, '/admin/clients');
    check($status === 403, 'Moderator accessed client management.');
    [$status] = request($client, '/admin/reviews');
    check($status === 403, 'Moderator accessed review moderation without permission.');
    [$status] = request($client, '/admin/contact-messages');
    check($status === 403, 'Moderator accessed contact messages without permission.');
    [$status] = request($client, '/admin/reports/insights.csv');
    check($status === 403, 'Moderator without report permission exported analytics.');
    [, , $moderatorHome] = request($client, '/admin');
    [$status] = request($client, '/admin/clients/'.$adminCreatedClientId, [
        '_token' => csrf($moderatorHome), '_method' => 'DELETE',
    ]);
    check($status === 403, 'Moderator client management action returned HTTP '.$status.' instead of 403.');
    [$status] = request($client, '/admin/reviews/'.$syntheticReviewId, [
        '_token' => csrf($moderatorHome), '_method' => 'DELETE',
    ]);
    check($status === 403, 'Moderator review action bypassed its permission check.');
    [$status] = request($client, '/admin/contact-messages/'.$testContactMessageId, [
        '_token' => csrf($moderatorHome), '_method' => 'DELETE',
    ]);
    check($status === 403, 'Moderator contact message action bypassed its permission check.');
    [, , $body] = request($client, '/admin');
    request($client, '/logout', ['_token' => csrf($body)]);
} finally {
    $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?');
    $delete->execute([hash('sha256', 'auth:127.0.0.2')]);
    $delete->execute([hash('sha256', 'auth:127.0.0.3')]);
    $delete->execute([hash('sha256', 'auth:127.0.0.4')]);
    $delete->execute([hash('sha256', 'auth:127.0.0.5')]);
    $delete->execute([hash('sha256', 'auth:127.0.0.6')]);
    $delete->execute([hash('sha256', 'auth:127.0.0.7')]);
    $delete->execute([hash('sha256', 'legal-chat:127.0.0.2')]);
    if (isset($lawyerUserId)) {
        $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key IN (?, ?)');
        $delete->execute([
            hash('sha256', 'profile-assistant:'.$lawyerUserId.':analyze'),
            hash('sha256', 'profile-assistant:'.$lawyerUserId.':write'),
        ]);
    }
    if ($acceptedId !== null) {
        $delete = $db->prepare('DELETE FROM consultation_requests WHERE id = ?');
        $delete->execute([$acceptedId]);
    }
    if ($adminUserId !== null) {
        $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key IN (?, ?)');
        $delete->execute([
            hash('sha256', 'admin-insights:'.$adminUserId.':generate'),
            hash('sha256', 'admin-insights:'.$adminUserId.':chat'),
        ]);
        $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key IN (?, ?, ?)');
        $delete->execute([
            hash('sha256', 'admin-assistant:'.$adminUserId.':ask'),
            hash('sha256', 'admin-assistant:'.$adminUserId.':confirm'),
            hash('sha256', 'admin-assistant:'.$adminUserId.':discard'),
        ]);
        $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE admin_id = ?');
        $delete->execute([$adminUserId]);
    }
    if ($restrictedAdminUserId !== null) {
        $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE admin_id = ?');
        $delete->execute([$restrictedAdminUserId]);
    }
    if ($testContactMessageId !== null) {
        $delete = $db->prepare('DELETE FROM contact_messages WHERE id = ?');
        $delete->execute([$testContactMessageId]);
    }
    if ($syntheticReviewId !== null) {
        $delete = $db->prepare('DELETE FROM lawyer_reviews WHERE id = ?');
        $delete->execute([$syntheticReviewId]);
    }
    if ($testNotificationIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($testNotificationIds), '?'));
        $delete = $db->prepare('DELETE FROM admin_notifications WHERE id IN ('.$placeholders.')');
        $delete->execute($testNotificationIds);
    }
    if ($caseAssistantTaskId !== null) {
        $delete = $db->prepare('DELETE FROM case_assistant_tasks WHERE id = ?');
        $delete->execute([$caseAssistantTaskId]);
    }
    if ($adminCreatedLawyerId !== null && is_string($adminCreatedLawyerEmail)) {
        $select = $db->prepare('SELECT l.user_id FROM lawyers l
            JOIN users u ON u.id = l.user_id
            WHERE l.id = ? AND u.email = ? AND u.deleted_at IS NOT NULL AND l.deleted_at IS NOT NULL');
        $select->execute([$adminCreatedLawyerId, $adminCreatedLawyerEmail]);
        $ownerId = $select->fetchColumn();
        if ($ownerId === false) {
            throw new RuntimeException('The synthetic deactivated lawyer no longer matches its test account.');
        }
        $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
        $delete->execute(['App\\Models\\Lawyer', $adminCreatedLawyerId]);
        $delete->execute(['App\\Models\\User', $ownerId]);
        $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?');
        $delete->execute(['App\\Models\\Lawyer', $adminCreatedLawyerId]);
        $delete = $db->prepare('DELETE FROM lawyers WHERE id = ? AND user_id = ? AND deleted_at IS NOT NULL');
        $delete->execute([$adminCreatedLawyerId, $ownerId]);
        check($delete->rowCount() === 1, 'Synthetic managed lawyer cleanup failed.');
    }
    foreach ([$restrictedDeniedLawyerEmail, $restrictedPendingLawyerEmail] as $restrictedLawyerEmail) {
        if (! is_string($restrictedLawyerEmail)) {
            continue;
        }
        $select = $db->prepare('SELECT l.id FROM lawyers l JOIN users u ON u.id = l.user_id WHERE u.email = ?');
        $select->execute([$restrictedLawyerEmail]);
        $restrictedLawyerId = $select->fetchColumn();
        if ($restrictedLawyerId !== false) {
            $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
            $delete->execute(['App\\Models\\Lawyer', $restrictedLawyerId]);
            $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?');
            $delete->execute(['App\\Models\\Lawyer', $restrictedLawyerId]);
            $delete = $db->prepare('DELETE FROM lawyers WHERE id = ?');
            $delete->execute([$restrictedLawyerId]);
        }
    }
    foreach ([$email, $lawyerEmail, $adminEmail, $moderatorEmail, $otherEmail, $foreignClientEmail,
        $adminCreatedLawyerEmail, $adminCreatedStaffEmail, $managedClientEmail, $restrictedAdminEmail,
        $restrictedDeniedLawyerEmail, $restrictedPendingLawyerEmail] as $syntheticEmail) {
        $select = $db->prepare('SELECT id FROM users WHERE email = ?');
        $select->execute([$syntheticEmail]);
        $id = $select->fetchColumn();
        if ($id !== false) {
            $delete = $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?');
            $delete->execute([hash('sha256', 'message:'.$id)]);
            $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?');
            $delete->execute(['App\\Models\\User', $id]);
            $delete = $db->prepare('DELETE FROM users WHERE id = ?');
            $delete->execute([$id]);
        }
    }
    foreach ([[$fixtureLawyerId, $fixtureSlug], [$foreignLawyerId, $foreignSlug]] as [$id, $slug]) {
        if ($id !== null) {
            $delete = $db->prepare('DELETE FROM lawyer_availability WHERE lawyer_id = ?');
            $delete->execute([$id]);
            if ($id === $fixtureLawyerId) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\Lawyer', $id]);
            }
            if ($adminCreatedClientId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\User', $adminCreatedClientId]);
            }
            if ($adminCreatedLawyerId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\Lawyer', $adminCreatedLawyerId]);
            }
            if ($adminCreatedSpecializationId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\Specialization', $adminCreatedSpecializationId]);
                $delete = $db->prepare('DELETE FROM specializations WHERE id = ?');
                $delete->execute([$adminCreatedSpecializationId]);
            }
            if ($adminCreatedStaffId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\User', $adminCreatedStaffId]);
            }
            if ($pendingId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\ConsultationRequest', $pendingId]);
            }
            $delete = $db->prepare('DELETE FROM admin_notifications WHERE subject_type = ? AND subject_id = ?');
            $delete->execute(['App\\Models\\Lawyer', $id]);
            if ($id === $fixtureLawyerId && $credentialDocumentId !== null) {
                $delete = $db->prepare('DELETE FROM admin_audit_logs WHERE subject_type = ? AND subject_id = ?');
                $delete->execute(['App\\Models\\LawyerDocument', $credentialDocumentId]);
                $delete = $db->prepare('DELETE FROM lawyer_documents WHERE id = ? AND lawyer_id = ?');
                $delete->execute([$credentialDocumentId, $id]);
            }
            $delete = $db->prepare('DELETE FROM lawyers WHERE id = ? AND slug = ?');
            $delete->execute([$id, $slug]);
        }
    }
    if ($credentialTestPath !== null && is_file($credentialTestPath)) {
        unlink($credentialTestPath);
    }
    if ($credentialUploadSourcePath !== null && is_file($credentialUploadSourcePath)) {
        unlink($credentialUploadSourcePath);
    }
    if ($credentialDirectoryCreated && is_dir($credentialDirectory)
        && count(array_diff(scandir($credentialDirectory) ?: [], ['.', '..'])) === 0) {
        rmdir($credentialDirectory);
    }
    curl_close($client);
    if ($clientRevocationSession instanceof CurlHandle) {
        curl_close($clientRevocationSession);
    }
    if ($lawyerRevocationSession instanceof CurlHandle) {
        curl_close($lawyerRevocationSession);
    }
    if ($restrictedAdminClient instanceof CurlHandle) {
        curl_close($restrictedAdminClient);
    }
    if ($clientForAvailability instanceof CurlHandle) {
        curl_close($clientForAvailability);
    }
    if ($otherClient instanceof CurlHandle) {
        curl_close($otherClient);
    }
}
if ($adminCreatedLawyerId !== null) {
    $remainingLawyer = $db->prepare('SELECT COUNT(*) FROM lawyers WHERE id = ?');
    $remainingLawyer->execute([$adminCreatedLawyerId]);
    check((int) $remainingLawyer->fetchColumn() === 0, 'Synthetic administrator-created lawyer profile cleanup failed.');
}
$remainingChatLimit = $db->prepare('SELECT COUNT(*) FROM request_limits WHERE limiter_key = ?');
$remainingChatLimit->execute([hash('sha256', 'legal-chat:127.0.0.2')]);
check((int) $remainingChatLimit->fetchColumn() === 0, 'Synthetic legal-chat rate-limit cleanup failed.');
echo "HTTP authentication checks passed.\n";
