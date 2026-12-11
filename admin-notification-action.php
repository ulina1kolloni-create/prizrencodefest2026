<?php

declare(strict_types=1);

if (! in_array($user['role'], ['super_admin', 'admin', 'moderator'], true)) {
    http_response_code(403);
    exit('Forbidden.');
}

$db = database();
if ($path === '/admin/notifications/read-all' && ($_POST['_method'] ?? '') === '') {
    $update = $db->prepare('UPDATE admin_notifications SET read_at = NOW(), updated_at = NOW()
        WHERE recipient_id = ? AND read_at IS NULL');
    $update->execute([(int) $user['id']]);
    $_SESSION['status'] = 'All notifications marked as read.';
    header('Location: '.url('/admin/notifications'), true, 303);
    exit;
}

if (preg_match('~\A/admin/notifications/([1-9][0-9]{0,17})/read\z~', $path, $match)
    && ($_POST['_method'] ?? '') === 'PATCH') {
    $notificationId = filter_var($match[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($notificationId === false) {
        http_response_code(404);
        exit('Notification not found.');
    }
    $update = $db->prepare('UPDATE admin_notifications SET read_at = NOW(), updated_at = NOW()
        WHERE id = ? AND recipient_id = ?');
    $update->execute([$notificationId, (int) $user['id']]);
    if ($update->rowCount() === 0) {
        $exists = $db->prepare('SELECT 1 FROM admin_notifications WHERE id = ? AND recipient_id = ? LIMIT 1');
        $exists->execute([$notificationId, (int) $user['id']]);
        if ($exists->fetchColumn() === false) {
            http_response_code(404);
            exit('Notification not found.');
        }
    }
    $_SESSION['status'] = 'Notification marked as read.';
    header('Location: '.url('/admin/notifications'), true, 303);
    exit;
}

http_response_code(405);
exit('Unsupported notification action.');
