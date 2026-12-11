<?php

declare(strict_types=1);

$requestedPage = $_GET['page'] ?? '1';
$page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6
    ? max(1, (int) $requestedPage) : 1;

try {
    $db = database();
    $scope = ' FROM users u INNER JOIN consultation_requests c ON c.user_id = u.id AND c.deleted_at IS NULL
        WHERE c.lawyer_id = (SELECT id FROM lawyers WHERE user_id = :user_id AND deleted_at IS NULL ORDER BY id LIMIT 1)
        AND u.deleted_at IS NULL';
    $count = $db->prepare('SELECT COUNT(DISTINCT u.id)'.$scope);
    $count->execute(['user_id' => $user['id']]);
    $total = (int) $count->fetchColumn();
    $query = $db->prepare('SELECT u.id, u.name, u.email, COUNT(c.id) AS request_count,
        (SELECT recent.created_at FROM consultation_requests recent
         WHERE recent.user_id = u.id AND recent.lawyer_id = c.lawyer_id AND recent.deleted_at IS NULL
         ORDER BY recent.created_at DESC, recent.id DESC LIMIT 1) AS last_contact,
        (SELECT recent.status FROM consultation_requests recent
         WHERE recent.user_id = u.id AND recent.lawyer_id = c.lawyer_id AND recent.deleted_at IS NULL
         ORDER BY recent.created_at DESC, recent.id DESC LIMIT 1) AS last_status'
        .$scope.' GROUP BY u.id, u.name, u.email, c.lawyer_id ORDER BY u.name LIMIT 12 OFFSET :offset');
    $query->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * 12, PDO::PARAM_INT);
    $query->execute();
    $clients = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Lawyer clients database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Clients are currently unavailable.');
}

require __DIR__.'/views/lawyer-clients.php';
