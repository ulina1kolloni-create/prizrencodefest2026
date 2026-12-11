<?php

declare(strict_types=1);

$isLawyer = $user['role'] === 'lawyer';
$requestedPage = $_GET['page'] ?? '1';
$page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6
    ? max(1, (int) $requestedPage) : 1;

try {
    $db = database();
    $scope = $isLawyer
        ? 'c.lawyer_id = (SELECT id FROM lawyers WHERE user_id = :user_id AND deleted_at IS NULL ORDER BY id LIMIT 1)'
        : 'c.user_id = :user_id';
    $count = $db->prepare('SELECT COUNT(*) FROM consultation_requests c WHERE c.deleted_at IS NULL AND '.$scope);
    $count->execute(['user_id' => $user['id']]);
    $total = (int) $count->fetchColumn();
    $order = $isLawyer ? 'ASC' : 'DESC';
    $query = $db->prepare('SELECT c.id, c.status, c.message, c.created_at, u.name AS client_name, u.email AS client_email,
        l.name AS lawyer_name, l.specialization, l.city,
        (SELECT m.body FROM conversation_messages m WHERE m.consultation_request_id = c.id ORDER BY m.created_at '.$order.', m.id '.$order.' LIMIT 1) AS latest_body
        FROM consultation_requests c
        LEFT JOIN users u ON u.id = c.user_id AND u.deleted_at IS NULL
        LEFT JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL
        WHERE c.deleted_at IS NULL AND '.$scope.' ORDER BY c.created_at DESC, c.id DESC LIMIT 15 OFFSET :offset');
    $query->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * 15, PDO::PARAM_INT);
    $query->execute();
    $conversations = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Messages database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Messages are currently unavailable.');
}

require __DIR__.'/views/messages.php';
