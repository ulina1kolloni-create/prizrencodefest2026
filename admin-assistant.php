<?php

declare(strict_types=1);

require_once __DIR__.'/app/GroqAiService.php';
require_once __DIR__.'/app/AdminAssistantService.php';

function adminAssistantJson(array $payload, int $status = 200): never
{
    if ($status === 419) {
        header('HTTP/1.1 419 Page Expired', true, $status);
    } else {
        http_response_code($status);
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function adminAssistantRateLimit(PDO $db, int $userId, string $action, int $maximum): void
{
    $now = time();
    $key = hash('sha256', 'admin-assistant:'.$userId.':'.$action);
    $query = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start)
        VALUES (?, LAST_INSERT_ID(1), ?)
        ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)),
            window_start = IF(window_start <= ?, ?, window_start)');
    $query->execute([$key, $now, $now - 60, $now - 60, $now]);
    if ((int) $db->lastInsertId() > $maximum) {
        header('Retry-After: 60');
        adminAssistantJson(['message' => adminT('assistant.rate_limited')], 429);
    }
}

if (! Authentication::hasAdminPermission($user, 'dashboard')) {
    adminAssistantJson(['message' => adminT('permission_denied')], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || ! preg_match('~\A/admin/assistant/(ask|confirm|discard)\z~', $path, $route)) {
    adminAssistantJson(['message' => 'Not found.'], 404);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (! is_string($token) || ! hash_equals($_SESSION['csrf'] ?? '', $token)) {
    adminAssistantJson(['message' => adminT('assistant.csrf_error')], 419);
}

$contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
if (is_string($contentLength) && ctype_digit($contentLength) && (int) $contentLength > 8192) {
    adminAssistantJson(['message' => adminT('assistant.invalid_request')], 413);
}
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (! is_string($contentType) || stripos($contentType, 'application/json') !== 0) {
    adminAssistantJson(['message' => adminT('assistant.invalid_request')], 415);
}
$rawBody = file_get_contents('php://input');
$body = is_string($rawBody) && strlen($rawBody) <= 8192 ? json_decode($rawBody, true) : null;
if (! is_array($body)) {
    adminAssistantJson(['message' => adminT('assistant.invalid_request')], 422);
}

$action = $route[1];
if ($action === 'ask') {
    $question = $body['question'] ?? null;
    if (! is_string($question) || ! mb_check_encoding($question, 'UTF-8')
        || mb_strlen(trim(strip_tags($question)), 'UTF-8') < 3 || mb_strlen($question, 'UTF-8') > 500) {
        adminAssistantJson(['message' => adminT('assistant.invalid_request')], 422);
    }
    $question = trim(strip_tags($question));
} elseif ($action === 'confirm') {
    $confirmationToken = $body['token'] ?? null;
    if (! is_string($confirmationToken) || preg_match('/\A[a-f0-9]{48}\z/', $confirmationToken) !== 1) {
        adminAssistantJson(['message' => adminT('confirmation_invalid')], 422);
    }
} else {
    $confirmationToken = $body['token'] ?? null;
    $all = $body['all'] ?? false;
    if (! is_bool($all)
        || ($confirmationToken !== null
            && (! is_string($confirmationToken) || preg_match('/\A[a-f0-9]{48}\z/', $confirmationToken) !== 1))
        || (! $all && $confirmationToken === null)) {
        adminAssistantJson(['message' => adminT('confirmation_invalid')], 422);
    }
}

try {
    $db = database();
    adminAssistantRateLimit($db, (int) $user['id'], $action, $action === 'ask' ? 10 : 20);
    if ($action === 'ask') {
        $settings = require __DIR__.'/config.php';
        $service = new AdminAssistantService(
            $db,
            new GroqAiService($settings['chatbot']),
            static fn (string $key, array $parameters = []): string => adminT('assistant.'.$key, $parameters),
            $base,
        );
        set_time_limit(max((int) ini_get('max_execution_time'), $settings['chatbot']['groq_timeout'] + 15));
        adminAssistantJson($service->ask($question, $user));
    }

    $service = new AdminAssistantService(
        $db,
        new GroqAiService(['groq_api_key' => '', 'groq_model' => '']),
        static fn (string $key, array $parameters = []): string => adminT('assistant.'.$key, $parameters),
        $base,
    );
    if ($action === 'confirm') {
        adminAssistantJson($service->confirm($confirmationToken, $user));
    }
    adminAssistantJson($service->discard($confirmationToken, $all, (int) $user['id']));
} catch (AdminAssistantException $exception) {
    if ($exception->getPrevious() instanceof GroqAiException) {
        $providerException = $exception->getPrevious();
        $httpStatus = $providerException->httpStatus === null ? '' : ', HTTP '.$providerException->httpStatus;
        $providerStatus = $providerException->providerStatus === null ? '' : ', provider '.$providerException->providerStatus;
        error_log('Admin assistant Groq request failed ('.$providerException->reason.$httpStatus.$providerStatus.').');
    }
    adminAssistantJson(['message' => $exception->getMessage()], $exception->httpStatus);
} catch (PDOException $exception) {
    error_log('Admin assistant database request failed (SQLSTATE '.$exception->getCode().').');
    adminAssistantJson(['message' => adminT('assistant.ai_unavailable')], 503);
} catch (Throwable $exception) {
    error_log('Admin assistant request failed ('.get_class($exception).').');
    adminAssistantJson(['message' => adminT('assistant.ai_unavailable')], 503);
}
