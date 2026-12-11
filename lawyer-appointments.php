<?php

declare(strict_types=1);

$requestedPage = $_GET['page'] ?? '1';
$page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6
    ? max(1, (int) $requestedPage) : 1;
try {
    $db = database();
    $count = $db->prepare('SELECT COUNT(*) FROM consultation_requests c INNER JOIN lawyers l ON l.id = c.lawyer_id WHERE l.user_id = ? AND l.deleted_at IS NULL AND c.deleted_at IS NULL');
    $count->execute([$user['id']]);
    $total = (int) $count->fetchColumn();
    $query = $db->prepare('SELECT c.id, c.status, c.message, c.created_at, c.appointment_at, u.name AS client_name, u.email AS client_email FROM consultation_requests c INNER JOIN lawyers l ON l.id = c.lawyer_id LEFT JOIN users u ON u.id = c.user_id AND u.deleted_at IS NULL WHERE l.user_id = :user_id AND l.deleted_at IS NULL AND c.deleted_at IS NULL ORDER BY c.created_at DESC LIMIT 12 OFFSET :offset');
    $query->bindValue(':user_id', (int) $user['id'], PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * 12, PDO::PARAM_INT);
    $query->execute();
    $appointments = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('Lawyer appointments database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Appointments are currently unavailable.');
}

$statusError = $_SESSION['appointment_status_error'] ?? null;
unset($_SESSION['appointment_status_error']);
require __DIR__.'/views/lawyer-appointments.php';
