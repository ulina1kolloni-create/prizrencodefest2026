<?php

declare(strict_types=1);

$requestedStatus = $_POST['status'] ?? '';
if (! is_string($requestedStatus) || ! in_array($requestedStatus, ['accepted', 'declined', 'completed'], true)) {
    http_response_code(422);
    exit('Invalid appointment status.');
}
$requestedPage = $_POST['page'] ?? '1';
$page = is_string($requestedPage) && ctype_digit($requestedPage) && strlen($requestedPage) <= 6
    ? max(1, (int) $requestedPage) : 1;

try {
    $db = database();
    $db->beginTransaction();
    $profile = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL FOR UPDATE');
    $profile->execute([$user['id']]);
    $profileId = $profile->fetchColumn();
    if ($profileId === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Not found.');
    }
    $query = $db->prepare('SELECT id, appointment_at FROM consultation_requests WHERE id = ? AND lawyer_id = ? AND deleted_at IS NULL FOR UPDATE');
    $query->execute([$matches[1], $profileId]);
    $appointment = $query->fetch(PDO::FETCH_ASSOC);
    if ($appointment === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Not found.');
    }
    $error = null;
    if ($requestedStatus === 'accepted' && $appointment['appointment_at'] !== null) {
        $when = new DateTimeImmutable($appointment['appointment_at'], new DateTimeZone('UTC'));
        if ($when < new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            $error = t('ui.appointment_time_passed');
        } else {
            $conflict = $db->prepare("SELECT 1 FROM consultation_requests WHERE lawyer_id = ? AND id <> ? AND appointment_at = ? AND status = 'accepted' AND deleted_at IS NULL LIMIT 1");
            $conflict->execute([$profileId, $appointment['id'], $appointment['appointment_at']]);
            if ($conflict->fetchColumn() !== false) {
                $error = t('ui.slot_unavailable');
            }
        }
    }
    if ($error !== null) {
        $db->rollBack();
        $_SESSION['appointment_status_error'] = $error;
    } else {
        $update = $db->prepare('UPDATE consultation_requests SET status = ?, updated_at = NOW() WHERE id = ?');
        $update->execute([$requestedStatus, $appointment['id']]);
        $db->commit();
        $_SESSION['status'] = t('ui.request_status_saved');
    }
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Appointment status database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The appointment status could not be updated.');
}
header('Location: '.url('/lawyer/appointments').($page > 1 ? '?page='.$page : ''), true, 303);
