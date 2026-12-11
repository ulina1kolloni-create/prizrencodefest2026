<?php

declare(strict_types=1);

require_once __DIR__.'/app/LegalChatAssistant.php';

function legalChatJson(array $payload, int $status = 200): never
{
    if ($status === 419) {
        header('HTTP/1.1 419 Page Expired', true, 419);
    } else {
        http_response_code($status);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($user !== null && $user['role'] !== 'client') {
    legalChatJson(['message' => t('chat.error')], 403);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (! is_string($token) || ! hash_equals($_SESSION['csrf'], $token)) {
    legalChatJson(['message' => t('chat.error')], 419);
}

$db = database();
$now = time();
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$rateKey = hash('sha256', 'legal-chat:'.$ip);
$limit = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start) VALUES (?, LAST_INSERT_ID(1), ?) ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)), window_start = IF(window_start <= ?, ?, window_start)');
$limit->execute([$rateKey, $now, $now - 60, $now - 60, $now]);
if ((int) $db->lastInsertId() > 20) {
    header('Retry-After: 60');
    legalChatJson(['message' => t('chat.error')], 429);
}

if ($path === '/ai-assistant/reset') {
    unset($_SESSION['legal_chat_history']);
    legalChatJson(['ok' => true]);
}

$request = file_get_contents('php://input');
$payload = is_string($request) ? json_decode($request, true) : null;
$message = is_array($payload) && is_string($payload['message'] ?? null) ? trim(strip_tags($payload['message'])) : '';
if (! mb_check_encoding($message, 'UTF-8') || mb_strlen($message, 'UTF-8') < 2 || mb_strlen($message, 'UTF-8') > 2000) {
    legalChatJson(['message' => t('chat.error')], 422);
}

$settings = require __DIR__.'/config.php';
try {
    $assistant = new LegalChatAssistant($db, $settings['chatbot']);
    $history = $_SESSION['legal_chat_history'] ?? [];
    $classification = $assistant->classify($message, is_array($history) ? $history : [], $locale);
    if ($classification['urgent_assistance']) {
        $reply = ($locale === 'sq'
            ? 'Situata mund të përfshijë rrezik urgjent. Nëse ka rrezik të menjëhershëm ose kërcënime serioze, kontaktoni shërbimet emergjente ose një avokat sa më shpejt. '
            : 'This situation may involve urgent danger. If there is immediate risk or serious threat, contact emergency services or seek legal assistance promptly. ')
            .($classification['follow_up_question'] ?? '');
    } elseif ($classification['follow_up_needed']) {
        $reply = $classification['follow_up_question']
            ?? ($locale === 'sq'
                ? 'Më tregoni pak më shumë rreth situatës suaj dhe vendndodhjes ligjore që zbatohet.'
                : 'Tell me a little more about the situation and which jurisdiction applies.');
    } elseif ($classification['primary_specialization'] === null) {
        $reply = $locale === 'sq'
            ? 'Nuk jam ende i sigurt se cila fushë ligjore i përshtatet situatës suaj.'
            : 'I am not yet sure which area of law fits your situation.';
    } else {
        $reply = ($locale === 'sq'
            ? 'Bazuar në situatën që përshkruat, rekomandimi kryesor është '
            : 'Based on what you described, the primary recommendation is ')
            .($locale === 'sq'
                ? specialtyLabel($classification['primary_specialization'])
                : $classification['primary_specialization']).'. '.($classification['reason'] ?? '').' '
            .($locale === 'sq'
                ? 'Ky është një rekomandim paraprak, jo këshillë ligjore apo vendim juridik.'
                : 'This is a preliminary recommendation, not legal advice or a legal determination.');
    }
    $history = is_array($history) ? $history : [];
    $history[] = ['role' => 'user', 'content' => $message];
    $history[] = ['role' => 'assistant', 'content' => $reply];
    $_SESSION['legal_chat_history'] = array_slice($history, -12);
} catch (PDOException $exception) {
    error_log('Legal chat database query failed (SQLSTATE '.$exception->getCode().').');
    legalChatJson(['message' => t('chat.error')], 503);
} catch (RuntimeException $exception) {
    $reason = $exception instanceof GroqAiException ? $exception->reason : get_class($exception);
    error_log('Legal chat AI request failed ('.$reason.').');
    $message = $exception instanceof GroqAiException && $exception->reason === 'configuration_missing'
        ? t('ai.groq_config_missing')
        : t('chat.ai_unavailable');
    legalChatJson(['message' => $message], 503);
}

legalChatJson(['reply' => $reply, 'classification' => $classification]);
