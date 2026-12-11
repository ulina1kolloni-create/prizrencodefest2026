<?php

declare(strict_types=1);

require_once __DIR__.'/app/ProfileImprovementAssistant.php';

function profileAssistantJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (! is_string($token) || ! hash_equals($_SESSION['csrf'] ?? '', $token)) {
    profileAssistantJson(['message' => t('chat.error')], 419);
}
if ($user === null || $user['role'] !== 'lawyer') {
    profileAssistantJson(['message' => t('chat.error')], 403);
}

$action = match ($path) {
    '/lawyer/profile-assistant/analyze' => 'analyze',
    '/lawyer/profile-assistant/write' => 'write',
    '/lawyer/profile-assistant/save' => 'save',
    default => null,
};
if ($action === null) {
    profileAssistantJson(['message' => t('chat.error')], 404);
}

$request = file_get_contents('php://input');
$payload = is_string($request) ? json_decode($request, true) : null;
if (! is_array($payload)) {
    profileAssistantJson(['message' => t('chat.error')], 422);
}

if (in_array($action, ['analyze', 'write'], true)) {
    $consent = $payload['consent'] ?? null;
    if (! in_array($consent, [true, 1, '1', 'yes', 'on'], true)) {
        profileAssistantJson(['message' => t('profile_assistant.consent_required')], 422);
    }
}

try {
    $db = database();
    $profileQuery = $db->prepare('SELECT id, user_id, name, title, specialization, specialization_description,
        city, years_experience, languages, summary, biography, services, qualifications, education, email, phone,
        verification_status, verified_at, is_demo
        FROM lawyers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $profileQuery->execute([(int) $user['id']]);
    $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Lawyer profile assistant database lookup failed (SQLSTATE '.$exception->getCode().').');
    profileAssistantJson(['message' => t('chat.error')], 503);
}

if ($profile === false) {
    profileAssistantJson(['message' => t('profile_assistant.create_first')], 404);
}

if (in_array($action, ['analyze', 'write'], true)) {
    $now = time();
    $rateLimit = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start)
        VALUES (?, LAST_INSERT_ID(1), ?)
        ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)),
            window_start = IF(window_start <= ?, ?, window_start)');
    $rateLimit->execute([
        hash('sha256', 'profile-assistant:'.$user['id'].':'.$action),
        $now,
        $now - 60,
        $now - 60,
        $now,
    ]);
    $maximum = $action === 'analyze' ? 5 : 10;
    if ((int) $db->lastInsertId() > $maximum) {
        header('Retry-After: 60');
        profileAssistantJson(['message' => t('chat.error')], 429);
    }

    $settings = require __DIR__.'/config.php';
    $assistant = new ProfileImprovementAssistant($settings['chatbot']);
    try {
        if ($action === 'analyze') {
            set_time_limit(max((int) ini_get('max_execution_time'), (int) ($settings['chatbot']['groq_timeout'] ?? 90) + 15));
            profileAssistantJson($assistant->analyze($profile, $locale));
        }

        $field = $payload['field'] ?? null;
        $style = $payload['style'] ?? null;
        $draft = $payload['draft'] ?? null;
        $limits = ['biography' => 10000, 'specialization_description' => 1200, 'services' => 5000, 'summary' => 300];
        if (! is_string($field) || ! isset($limits[$field])
            || ! is_string($style) || ! in_array($style, ['formal', 'approachable', 'modern'], true)
            || ($draft !== null && (! is_string($draft) || ! mb_check_encoding($draft, 'UTF-8') || mb_strlen($draft, 'UTF-8') > 10000))) {
            profileAssistantJson(['message' => t('profile_assistant.invalid_fields')], 422);
        }
        set_time_limit(max((int) ini_get('max_execution_time'), (int) ($settings['chatbot']['groq_timeout'] ?? 90) + 15));
        $text = $assistant->write($profile, $field, $style, $draft, $locale);
        profileAssistantJson(['field' => $field, 'text' => $text]);
    } catch (RuntimeException $exception) {
        $reason = $exception instanceof GroqAiException ? $exception->reason : get_class($exception);
        error_log('Lawyer profile assistant AI request failed ('.$reason.').');
        $message = $exception instanceof GroqAiException && $exception->reason === 'configuration_missing'
            ? t('ai.groq_config_missing')
            : t('chat.ai_unavailable');
        profileAssistantJson(['message' => $message], 503);
    }
}

$changes = $payload['changes'] ?? null;
$limits = ['biography' => 10000, 'specialization_description' => 1200, 'services' => 5000, 'summary' => 300];
if (! is_array($changes) || $changes === []) {
    profileAssistantJson(['message' => t('profile_assistant.invalid_fields')], 422);
}
foreach ($changes as $field => $value) {
    if (! is_string($field) || ! isset($limits[$field]) || ! is_string($value)
        || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limits[$field]
        || trim($value) === '' || ($field === 'biography' && mb_strlen(trim($value), 'UTF-8') < 40)) {
        profileAssistantJson(['message' => t('profile_assistant.invalid_fields')], 422);
    }
    $changes[$field] = trim($value);
}

try {
    $db->beginTransaction();
    $assignments = implode(', ', array_map(static fn (string $field): string => '`'.$field.'` = ?', array_keys($changes)));
    $update = $db->prepare('UPDATE lawyers SET '.$assignments.',
        is_demo = 0, verified_at = NULL, verification_status = ?, updated_at = NOW()
        WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
    $update->execute(array_merge(array_values($changes), ['pending', $profile['id'], $user['id']]));

    $notification = $db->prepare('INSERT INTO admin_notifications
        (recipient_id, type, title, body, subject_type, subject_id, created_at, updated_at)
        SELECT id, ?, ?, ?, ?, ?, NOW(), NOW() FROM users
        WHERE is_active = 1 AND deleted_at IS NULL
          AND (role = ? OR (role = ? AND JSON_CONTAINS(COALESCE(admin_permissions, JSON_ARRAY()), JSON_QUOTE(?))) OR role = ?)');
    $notification->execute([
        'verifications',
        'Lawyer profile updated',
        $profile['name'].' approved AI-assisted profile changes and requested profile review.',
        'App\\Models\\Lawyer',
        $profile['id'],
        'super_admin',
        'admin',
        'verifications',
        'moderator',
    ]);
    $db->commit();
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Lawyer profile assistant save failed (SQLSTATE '.$exception->getCode().').');
    profileAssistantJson(['message' => t('chat.error')], 503);
}

$message = t('profile_assistant.saved');
$_SESSION['status'] = $message;
profileAssistantJson([
    'message' => $message,
    'profile' => $changes,
]);
