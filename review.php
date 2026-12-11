<?php

declare(strict_types=1);

try {
    $db = database();
    $db->beginTransaction();
    $statement = $db->prepare('SELECT c.id, c.lawyer_id, c.status, l.slug FROM consultation_requests c LEFT JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL WHERE c.id = ? AND c.user_id = ? AND c.deleted_at IS NULL FOR UPDATE');
    $statement->execute([$matches[1], $user['id']]);
    $consultation = $statement->fetch(PDO::FETCH_ASSOC);
    if ($consultation === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Not found.');
    }
    if ($consultation['status'] !== 'completed') {
        $db->rollBack();
        http_response_code(403);
        exit('Forbidden.');
    }
    $rating = $_POST['rating'] ?? '';
    $comment = $_POST['comment'] ?? '';
    if (! is_string($rating) || ! preg_match('/^[1-5]$/', $rating)
        || ! is_string($comment) || ! mb_check_encoding($comment, 'UTF-8') || mb_strlen($comment, 'UTF-8') > 2000) {
        $db->rollBack();
        http_response_code(422);
        exit($locale === 'sq' ? 'Vlerësimi ose komenti nuk është i vlefshëm.' : 'Invalid rating or comment.');
    }
    $exists = $db->prepare('SELECT 1 FROM lawyer_reviews WHERE consultation_request_id = ?');
    $exists->execute([$consultation['id']]);
    if ($exists->fetchColumn() !== false) {
        $db->rollBack();
        http_response_code(409);
        exit(t('ui.review_already_submitted'));
    }
    $insert = $db->prepare('INSERT INTO lawyer_reviews (consultation_request_id, lawyer_id, user_id, rating, comment, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([$consultation['id'], $consultation['lawyer_id'], $user['id'], (int) $rating, trim($comment) === '' ? null : $comment]);
    $db->commit();
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if (($exception->errorInfo[1] ?? null) === 1062) {
        http_response_code(409);
        exit(t('ui.review_already_submitted'));
    }
    error_log('Review database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The review could not be saved.');
}

$_SESSION['status'] = t('ui.review_saved');
header('Location: '.url('/lawyers/'.rawurlencode((string) $consultation['slug'])), true, 303);
