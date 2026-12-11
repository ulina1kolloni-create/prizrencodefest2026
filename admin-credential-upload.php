<?php

declare(strict_types=1);

if (! Authentication::hasAdminPermission($user, 'verifications')) {
    http_response_code(403);
    exit('Forbidden.');
}

$lawyerId = filter_var($matches[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$upload = $_FILES['credential'] ?? null;
if ($lawyerId === false || ! is_array($upload)
    || ! is_int($upload['error'] ?? null) || $upload['error'] !== UPLOAD_ERR_OK
    || ! is_int($upload['size'] ?? null) || $upload['size'] < 1
    || ! is_string($upload['tmp_name'] ?? null) || ! is_uploaded_file($upload['tmp_name'])
    || ! is_string($upload['name'] ?? null)) {
    http_response_code(422);
    exit('Upload a valid credential document.');
}
if ($upload['size'] > 5 * 1024 * 1024) {
    http_response_code(422);
    exit('Credential documents must be 5 MB or smaller.');
}
if (! extension_loaded('fileinfo')) {
    error_log('Lawyer credential upload requires the PHP fileinfo extension.');
    http_response_code(503);
    exit('Credential documents are temporarily unavailable.');
}

$originalName = basename(str_replace('\\', '/', $upload['name']));
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
$signature = file_get_contents($upload['tmp_name'], false, null, 0, 8);
$validTypes = [
    'application/pdf' => ['extensions' => ['pdf'], 'signature' => static fn (string $bytes): bool => str_starts_with($bytes, '%PDF-'), 'extension' => 'pdf'],
    'image/jpeg' => ['extensions' => ['jpg', 'jpeg'], 'signature' => static fn (string $bytes): bool => str_starts_with($bytes, "\xFF\xD8\xFF"), 'extension' => 'jpg'],
    'image/png' => ['extensions' => ['png'], 'signature' => static fn (string $bytes): bool => str_starts_with($bytes, "\x89PNG\r\n\x1A\n"), 'extension' => 'png'],
];
$type = is_string($mime) ? ($validTypes[$mime] ?? null) : null;
if ($type === null || ! in_array($extension, $type['extensions'], true)
    || ! is_string($signature) || ! $type['signature']($signature)) {
    http_response_code(422);
    exit('Upload a valid PDF, JPG, or PNG credential document.');
}

$originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'credential.'.$extension;
$originalName = mb_substr($originalName, 0, 255, 'UTF-8');
$storedPath = null;
$storageDirectory = dirname(__DIR__).'/storage/private/lawyer-credentials';

try {
    $db = database();
    $db->beginTransaction();
    $lawyerQuery = $db->prepare('SELECT id FROM lawyers
        WHERE id = ? AND is_demo = 0 AND deleted_at IS NULL FOR UPDATE');
    $lawyerQuery->execute([$lawyerId]);
    if ($lawyerQuery->fetchColumn() === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Lawyer profile not found.');
    }

    if (! is_dir($storageDirectory)
        && ! mkdir($storageDirectory, 0750, true)
        && ! is_dir($storageDirectory)) {
        throw new RuntimeException('Could not create private lawyer credential storage.');
    }
    if (! is_writable($storageDirectory)) {
        throw new RuntimeException('Private lawyer credential storage is not writable.');
    }

    $filename = bin2hex(random_bytes(16)).'.'.$type['extension'];
    $storedPath = $storageDirectory.DIRECTORY_SEPARATOR.$filename;
    if (! move_uploaded_file($upload['tmp_name'], $storedPath)) {
        $storedPath = null;
        throw new RuntimeException('Could not move uploaded lawyer credential into private storage.');
    }

    $databasePath = 'lawyer-credentials/'.$filename;
    $document = $db->prepare('INSERT INTO lawyer_documents
        (lawyer_id, uploaded_by, file_path, original_name, created_at, updated_at)
        VALUES (?, ?, ?, ?, NOW(), NOW())');
    $document->execute([$lawyerId, (int) $user['id'], $databasePath, $originalName]);
    $documentId = (int) $db->lastInsertId();

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $ip = null;
    }
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $agent = is_string($agent) && mb_check_encoding($agent, 'UTF-8')
        ? mb_substr($agent, 0, 1000, 'UTF-8')
        : '';
    $audit = $db->prepare('INSERT INTO admin_audit_logs
        (admin_id, action, subject_type, subject_id, old_values, new_values, ip_address, user_agent, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $audit->execute([
        (int) $user['id'],
        'lawyer_credential_uploaded',
        'App\\Models\\LawyerDocument',
        $documentId,
        json_encode([], JSON_THROW_ON_ERROR),
        json_encode(['original_name' => $originalName], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        $ip,
        $agent,
    ]);
    $db->commit();
} catch (PDOException $exception) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($storedPath !== null && is_file($storedPath)) {
        unlink($storedPath);
    }
    error_log('Lawyer credential upload database failure (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Credential documents are temporarily unavailable.');
} catch (RuntimeException $exception) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($storedPath !== null && is_file($storedPath)) {
        unlink($storedPath);
    }
    error_log('Lawyer credential upload failed: '.$exception->getMessage());
    http_response_code(500);
    exit('The credential document could not be stored.');
}

$_SESSION['status'] = adminT('flash.credential_uploaded');
header('Location: '.url('/admin/verifications'), true, 303);
exit;
