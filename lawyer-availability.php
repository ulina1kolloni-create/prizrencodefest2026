<?php

declare(strict_types=1);

$weekdays = range(0, 6);
$availability = [];
foreach ($weekdays as $weekday) {
    $availability[$weekday] = ['enabled' => false, 'start' => '09:00', 'end' => '17:00'];
}
$errors = [];
$old = null;

try {
    $db = database();
    $profileQuery = $db->prepare('SELECT id FROM lawyers WHERE user_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $profileQuery->execute([$user['id']]);
    $lawyerId = $profileQuery->fetchColumn();
    if ($lawyerId === false) {
        $_SESSION['status'] = t('availability.profile_required');
        header('Location: '.url('/lawyer/profile/edit'), true, 303);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $enabled = $_POST['enabled'] ?? [];
        $starts = $_POST['start'] ?? [];
        $ends = $_POST['end'] ?? [];
        if (! is_array($enabled) || ! is_array($starts) || ! is_array($ends)) {
            $errors['schedule'] = t('availability.invalid_schedule');
            $enabled = $starts = $ends = [];
        }

        $selectedDays = [];
        foreach ($enabled as $day) {
            if (! is_string($day) || ! ctype_digit($day) || (int) $day > 6) {
                $errors['schedule'] = t('availability.invalid_schedule');
                continue;
            }
            $selectedDays[] = (int) $day;
        }
        $selectedDays = array_values(array_unique($selectedDays));

        foreach ($weekdays as $weekday) {
            $isEnabled = in_array($weekday, $selectedDays, true);
            $start = $starts[$weekday] ?? '';
            $end = $ends[$weekday] ?? '';
            if (! is_string($start) || ! is_string($end)) {
                $errors['schedule'] = t('availability.invalid_schedule');
                continue;
            }
            $availability[$weekday] = [
                'enabled' => $isEnabled,
                'start' => $start,
                'end' => $end,
            ];
            if ($isEnabled && (! preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $start)
                || ! preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $end)
                || $start >= $end)) {
                $errors['schedule'] = t('availability.invalid_schedule');
            }
        }

        if ($errors === []) {
            $db->beginTransaction();
            $upsert = $db->prepare('INSERT INTO lawyer_availability
                (lawyer_id, weekday, start_time, end_time, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time), updated_at = NOW()');
            foreach ($selectedDays as $weekday) {
                $upsert->execute([
                    (int) $lawyerId,
                    $weekday,
                    $availability[$weekday]['start'].':00',
                    $availability[$weekday]['end'].':00',
                ]);
            }

            if ($selectedDays === []) {
                $delete = $db->prepare('DELETE FROM lawyer_availability WHERE lawyer_id = ?');
                $delete->execute([(int) $lawyerId]);
            } else {
                $placeholders = implode(', ', array_fill(0, count($selectedDays), '?'));
                $delete = $db->prepare('DELETE FROM lawyer_availability WHERE lawyer_id = ? AND weekday NOT IN ('.$placeholders.')');
                $delete->execute(array_merge([(int) $lawyerId], $selectedDays));
            }
            $db->commit();
            $_SESSION['status'] = t('availability.saved');
            header('Location: '.url('/lawyer/availability'), true, 303);
            exit;
        }
        $old = $availability;
    } else {
        $query = $db->prepare('SELECT weekday, start_time, end_time FROM lawyer_availability WHERE lawyer_id = ? ORDER BY weekday');
        $query->execute([(int) $lawyerId]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $weekday = (int) $row['weekday'];
            $availability[$weekday] = [
                'enabled' => true,
                'start' => substr((string) $row['start_time'], 0, 5),
                'end' => substr((string) $row['end_time'], 0, 5),
            ];
        }
    }
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Lawyer availability database error (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('Availability is currently unavailable.');
}

$title = t('lawyer_nav.availability').' — '.t('brand');
require __DIR__.'/views/lawyer-availability.php';
