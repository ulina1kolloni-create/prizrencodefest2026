<?php

declare(strict_types=1);

if (! Authentication::hasAdminPermission($user, 'verifications')) {
    http_response_code(403);
    exit('Forbidden.');
}

$lawyerId = filter_var($matches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$documentId = filter_var($matches[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($lawyerId === false || $documentId === false) {
    http_response_code(404);
    exit('Credential document not found.');
}

try {
    $query = database()->prepare('SELECT d.file_path, d.original_name
        FROM lawyer_documents d
        INNER JOIN lawyers l ON l.id = d.lawyer_id
        WHERE d.id = ? AND d.lawyer_id = ? AND l.is_demo = 0 AND l.deleted_at IS NULL');
    $query->execute([$documentId, $lawyerId]);
    $document = $query->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Lawyer credential lookup failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The credential document is currently unavailable.');
}

if ($document === false || ! is_string($document['file_path'])
    || ! str_starts_with($document['file_path'], 'lawyer-credentials/')) {
    http_response_code(404);
    exit('Credential document not found.');
}

$storageRoot = realpath(dirname(__DIR__).'/storage/private/lawyer-credentials');
$relativePath = substr($document['file_path'], strlen('lawyer-credentials/'));
$filePath = $storageRoot === false
    ? false
    : realpath($storageRoot.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
if ($storageRoot === false || $filePath === false
    || ! str_starts_with(strtolower($filePath), strtolower($storageRoot.DIRECTORY_SEPARATOR))
    || ! is_file($filePath) || ! is_readable($filePath)) {
    http_response_code(404);
    exit('Credential document not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
if (! is_string($mime) || ! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
    http_response_code(404);
    exit('Credential document not found.');
}

$originalName = basename(str_replace('\\', '/', (string) $document['original_name']));
$fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName) ?: 'credential';
header('Content-Type: '.$mime);
header('Content-Disposition: attachment; filename="'.$fallbackName.'"; filename*=UTF-8\'\''.rawurlencode($originalName));
header('Content-Length: '.(string) filesize($filePath));
header('X-Content-Type-Options: nosniff');
if (readfile($filePath) === false) {
    error_log('A stored lawyer credential could not be read.');
    http_response_code(500);
}
exit;
