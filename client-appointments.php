<?php

declare(strict_types=1);

try {
    $db = database();
} catch (PDOException $exception) {
    error_log('Client appointment database connection error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Appointments are currently unavailable.');
}

if ($path === '/appointments') {
    try {
        $count = $db->prepare('SELECT COUNT(*) FROM consultation_requests WHERE user_id = ? AND deleted_at IS NULL');
        $count->execute([$user['id']]);
        $total = (int) $count->fetchColumn();
        $pageValue = $_GET['page'] ?? '1';
        $page = is_string($pageValue) && ctype_digit($pageValue) ? max(1, (int) $pageValue) : 1;
        $pageCount = max(1, (int) ceil($total / 20));
        $page = min($page, $pageCount);

        $query = $db->prepare('SELECT c.id, c.status, c.message, c.created_at, c.appointment_at,
                l.name AS lawyer_name, l.slug AS lawyer_slug,
                r.id AS review_id, r.rating AS review_rating
            FROM consultation_requests c
            LEFT JOIN lawyers l ON l.id = c.lawyer_id AND l.deleted_at IS NULL
            LEFT JOIN lawyer_reviews r ON r.consultation_request_id = c.id
            WHERE c.user_id = ? AND c.deleted_at IS NULL
            ORDER BY COALESCE(c.appointment_at, c.created_at) DESC, c.id DESC
            LIMIT 20 OFFSET ?');
        $query->execute([$user['id'], ($page - 1) * 20]);
        $appointments = $query->fetchAll(PDO::FETCH_ASSOC);
        $formErrors = $_SESSION['appointment_errors'] ?? [];
        $formOld = $_SESSION['appointment_old'] ?? [];
        $formId = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT);
        unset($_SESSION['appointment_errors'], $_SESSION['appointment_old']);

        foreach ($appointments as &$appointment) {
            $appointment['appointment_input'] = '';
            if (is_string($appointment['appointment_at'])) {
                try {
                    $appointment['appointment_input'] = (new DateTimeImmutable(
                        $appointment['appointment_at'],
                        new DateTimeZone('UTC'),
                    ))->format('Y-m-d\TH:i');
                } catch (Exception) {
                    $appointment['appointment_input'] = '';
                }
            }
            if ((int) $formId === (int) $appointment['id'] && is_array($formOld)) {
                if (is_string($formOld['message'] ?? null)) {
                    $appointment['edit_message'] = $formOld['message'];
                }
                if (is_string($formOld['appointment_at'] ?? null)) {
                    $appointment['appointment_input'] = $formOld['appointment_at'];
                }
                $appointment['edit_errors'] = is_array($formErrors) ? $formErrors : [];
            }
        }
        unset($appointment);

        $title = t('appointment_management.history_title').' — '.t('brand');
        require __DIR__.'/views/client-appointments.php';
        exit;
    } catch (PDOException $exception) {
        error_log('Client appointment history database error (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('Appointment history is currently unavailable.');
    }
}

$requestId = (int) ($matches[1] ?? 0);
$isCancellation = ($matches[2] ?? '') === '/cancel';

try {
    $db->beginTransaction();
    $query = $db->prepare('SELECT id, lawyer_id, status FROM consultation_requests
        WHERE id = ? AND user_id = ? AND deleted_at IS NULL FOR UPDATE');
    $query->execute([$requestId, $user['id']]);
    $request = $query->fetch(PDO::FETCH_ASSOC);
    if ($request === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Not found.');
    }

    if ($isCancellation) {
        if (! in_array($request['status'], ['pending', 'accepted'], true)) {
            $db->rollBack();
            $_SESSION['status'] = t('appointment_management.cancel_unavailable');
            header('Location: '.url('/appointments'), true, 303);
            exit;
        }
        $update = $db->prepare("UPDATE consultation_requests SET status = 'cancelled', updated_at = NOW()
            WHERE id = ? AND user_id = ? AND status IN ('pending', 'accepted')");
        $update->execute([$requestId, $user['id']]);
        if ($update->rowCount() !== 1) {
            $db->rollBack();
            http_response_code(409);
            exit('Appointment could not be cancelled.');
        }
        $db->commit();
        $_SESSION['status'] = t('appointment_management.cancelled');
        header('Location: '.url('/appointments'), true, 303);
        exit;
    }

    if ($request['status'] !== 'pending') {
        $db->rollBack();
        $_SESSION['status'] = t('appointment_management.edit_unavailable');
        header('Location: '.url('/appointments'), true, 303);
        exit;
    }

    $message = $_POST['message'] ?? '';
    $appointmentAt = $_POST['appointment_at'] ?? '';
    $errors = [];
    if (! is_string($message) || ! mb_check_encoding($message, 'UTF-8')
        || mb_strlen(trim($message), 'UTF-8') < 20 || mb_strlen($message, 'UTF-8') > 5000) {
        $errors['message'] = t('appointment_management.message_required');
    }

    $appointmentDate = null;
    if (! is_string($appointmentAt) || $appointmentAt === '') {
        $errors['appointment_at'] = t('appointment_management.date_required');
    } else {
        $appointmentDate = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $appointmentAt,
            new DateTimeZone('UTC'),
        );
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($appointmentDate === false || ($dateErrors !== false
            && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $appointmentDate->format('Y-m-d\TH:i') !== $appointmentAt) {
            $appointmentDate = null;
            $errors['appointment_at'] = t('appointment_management.date_invalid');
        } elseif ($appointmentDate <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            $errors['appointment_at'] = t('appointment_management.date_future');
        }
    }

    if ($appointmentDate !== null) {
        $availability = $db->prepare('SELECT start_time, end_time FROM lawyer_availability
            WHERE lawyer_id = ? AND weekday = ?');
        $availability->execute([(int) $request['lawyer_id'], (int) $appointmentDate->format('w')]);
        $hours = $availability->fetch(PDO::FETCH_ASSOC);
        if ($hours !== false && ($appointmentDate->format('H:i:s') < $hours['start_time']
            || $appointmentDate->format('H:i:s') >= $hours['end_time'])) {
            $errors['appointment_at'] = t('appointment_management.outside_hours');
        }
    }

    if ($errors !== []) {
        $db->rollBack();
        $_SESSION['appointment_errors'] = $errors;
        $_SESSION['appointment_old'] = [
            'message' => is_string($message) ? mb_substr($message, 0, 5000, 'UTF-8') : '',
            'appointment_at' => is_string($appointmentAt) ? $appointmentAt : '',
        ];
        header('Location: '.url('/appointments?edit='.$requestId), true, 303);
        exit;
    }

    $update = $db->prepare("UPDATE consultation_requests SET message = ?, appointment_at = ?, updated_at = NOW()
        WHERE id = ? AND user_id = ? AND status = 'pending'");
    $update->execute([
        trim($message),
        $appointmentDate->format('Y-m-d H:i:s'),
        $requestId,
        $user['id'],
    ]);
    if ($update->rowCount() !== 1) {
        $check = $db->prepare("SELECT 1 FROM consultation_requests
            WHERE id = ? AND user_id = ? AND status = 'pending' AND deleted_at IS NULL");
        $check->execute([$requestId, $user['id']]);
        if ($check->fetchColumn() === false) {
            $db->rollBack();
            http_response_code(409);
            exit('Appointment could not be updated.');
        }
    }
    $db->commit();
    $_SESSION['status'] = t('appointment_management.updated');
    header('Location: '.url('/appointments'), true, 303);
    exit;
} catch (PDOException $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Client appointment update database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The appointment request could not be updated.');
}
