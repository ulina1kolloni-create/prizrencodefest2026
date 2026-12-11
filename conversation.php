<?php

declare(strict_types=1);

$conversationId = (int) $matches[1];
try {
    $db = database();
    $query = $db->prepare('SELECT c.id, c.user_id, c.lawyer_id, c.status, c.message, c.created_at, c.appointment_at,
        u.name AS client_name, l.name AS lawyer_name,
        (SELECT id FROM lawyers WHERE user_id = :user_id AND deleted_at IS NULL ORDER BY id LIMIT 1) AS current_lawyer_id
        FROM consultation_requests c
        LEFT JOIN users u ON u.id = c.user_id AND u.deleted_at IS NULL
        LEFT JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL
        WHERE c.id = :id AND c.deleted_at IS NULL');
    $query->execute(['user_id' => $user['id'], 'id' => $conversationId]);
    $conversation = $query->fetch(PDO::FETCH_ASSOC);
    if ($conversation === false) {
        http_response_code(404);
        exit('Conversation not found.');
    }
    if (! (($user['role'] === 'client' && (int) $conversation['user_id'] === (int) $user['id'])
        || ($user['role'] === 'lawyer' && $conversation['current_lawyer_id'] !== null && (int) $conversation['current_lawyer_id'] === (int) $conversation['lawyer_id']))) {
        http_response_code(403);
        exit('Forbidden.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $now = time();
        $limit = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start) VALUES (?, LAST_INSERT_ID(1), ?) ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)), window_start = IF(window_start <= ?, ?, window_start)');
        $limit->execute([hash('sha256', 'message:'.$user['id']), $now, $now - 60, $now - 60, $now]);
        if ((int) $db->lastInsertId() > 30) {
            http_response_code(429);
            header('Retry-After: 60');
            exit('Too many requests. Please try again later.');
        }
        $body = $_POST['body'] ?? null;
        if (! is_string($body) || ! mb_check_encoding($body, 'UTF-8') || trim($body) === '' || mb_strlen($body, 'UTF-8') > 5000) {
            $validation = require __DIR__.'/lang/'.$locale.'/validation.php';
            $error = is_string($body) && mb_check_encoding($body, 'UTF-8') && mb_strlen($body, 'UTF-8') > 5000
                ? $validation['max']['string'] : $validation['required'];
            $_SESSION['message_input'] = [
                'id' => $conversationId,
                'error' => str_replace([':attribute', ':max'], [$validation['attributes']['message'], '5000'], $error),
                'body' => is_string($body) && mb_check_encoding($body, 'UTF-8') ? mb_substr($body, 0, 5000, 'UTF-8') : '',
            ];
            header('Location: '.url('/consultation-requests/'.$conversationId.'/messages'), true, 303);
            exit;
        }
        $insert = $db->prepare('INSERT INTO conversation_messages (consultation_request_id, sender_id, body, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())');
        $insert->execute([$conversationId, $user['id'], trim($body)]);
        unset($_SESSION['message_input']);
        $_SESSION['status'] = t('ui.message_sent');
        header('Location: '.url('/consultation-requests/'.$conversationId.'/messages'), true, 303);
        exit;
    }

    $query = $db->prepare('SELECT m.sender_id, m.body, m.created_at, u.name AS sender_name FROM conversation_messages m
        LEFT JOIN users u ON u.id = m.sender_id AND u.deleted_at IS NULL
        WHERE m.consultation_request_id = ? ORDER BY m.created_at, m.id');
    $query->execute([$conversationId]);
    $messages = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Conversation database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The conversation is currently unavailable.');
}

$messageInput = $_SESSION['message_input'] ?? [];
$messageError = ($messageInput['id'] ?? null) === $conversationId ? $messageInput['error'] : null;
$messageOld = ($messageInput['id'] ?? null) === $conversationId ? $messageInput['body'] : '';
unset($_SESSION['message_input']);
require __DIR__.'/views/conversation.php';
