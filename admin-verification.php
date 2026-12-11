<?php

declare(strict_types=1);

if (! Authentication::hasAdminPermission($user, 'verifications')) {
    http_response_code(403);
    exit('Forbidden.');
}

$lawyerId = filter_var($matches[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$status = $_POST['verification_status'] ?? null;
$notes = $_POST['verification_notes'] ?? '';
$allowedStatuses = ['approved', 'rejected', 'documents_requested', 'pending'];
if ($lawyerId === false || ! is_string($status) || ! in_array($status, $allowedStatuses, true)
    || ! is_string($notes) || ! mb_check_encoding($notes, 'UTF-8') || mb_strlen($notes, 'UTF-8') > 3000) {
    http_response_code(422);
    exit('Invalid verification decision.');
}
$notes = trim($notes);
$notes = $notes === '' ? null : $notes;

try {
    $db = database();
    $db->beginTransaction();
    $select = $db->prepare('SELECT id, name, verification_status, verification_notes, verified_at
        FROM lawyers WHERE id = ? AND is_demo = 0 AND deleted_at IS NULL FOR UPDATE');
    $select->execute([$lawyerId]);
    $lawyer = $select->fetch(PDO::FETCH_ASSOC);
    if ($lawyer === false) {
        $db->rollBack();
        http_response_code(404);
        exit('Lawyer profile not found.');
    }

    $update = $db->prepare('UPDATE lawyers
        SET verification_status = ?, verification_notes = ?,
            verified_at = IF(? = \'approved\', COALESCE(verified_at, NOW()), NULL),
            updated_at = NOW()
        WHERE id = ?');
    $update->execute([$status, $notes, $status, $lawyerId]);

    $oldValues = json_encode([
        'verification_status' => $lawyer['verification_status'],
        'verification_notes' => $lawyer['verification_notes'],
        'verified_at' => $lawyer['verified_at'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $newValues = json_encode([
        'verification_status' => $status,
        'verification_notes' => $notes,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    if (! is_string($ipAddress) || filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
        $ipAddress = null;
    }
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $userAgent = is_string($userAgent) && mb_check_encoding($userAgent, 'UTF-8')
        ? mb_substr($userAgent, 0, 1000, 'UTF-8')
        : '';

    $audit = $db->prepare('INSERT INTO admin_audit_logs
        (admin_id, action, subject_type, subject_id, old_values, new_values, ip_address, user_agent, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $audit->execute([
        $user['id'],
        'lawyer_verification_'.$status,
        'App\\Models\\Lawyer',
        $lawyerId,
        $oldValues,
        $newValues,
        $ipAddress,
        $userAgent,
    ]);

    $administrators = $db->query("SELECT id, role, is_active, admin_permissions
        FROM users WHERE role IN ('super_admin', 'admin', 'moderator') AND is_active = 1 AND deleted_at IS NULL");
    $notification = $db->prepare('INSERT INTO admin_notifications
        (recipient_id, type, title, body, subject_type, subject_id, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
    foreach ($administrators as $administrator) {
        if (Authentication::hasAdminPermission($administrator, 'verifications')) {
            $notification->execute([
                $administrator['id'],
                'verifications',
                'Lawyer verification updated',
                $lawyer['name'].' verification status is now '.$status.'.',
                'App\\Models\\Lawyer',
                $lawyerId,
            ]);
        }
    }

    $db->commit();
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Lawyer verification update failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The verification decision could not be saved.');
}

$adminTranslations = require __DIR__.'/lang/'.$locale.'/admin.php';
$_SESSION['status'] = $adminTranslations['flash']['verification_saved'];
header('Location: '.url('/admin/verifications'), true, 303);
exit;
