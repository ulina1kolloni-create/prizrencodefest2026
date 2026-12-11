<?php

declare(strict_types=1);

$resource = $matches[1];
$section = $resource === 'reviews' ? 'reviews' : 'contact-messages';
$permission = $resource === 'reviews' ? 'reviews' : 'contact_messages';
$recordId = filter_var($matches[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$method = $_POST['_method'] ?? '';

if ($recordId === false || ! Authentication::hasAdminPermission($user, $permission)) {
    http_response_code($recordId === false ? 404 : 403);
    exit($recordId === false ? 'Record not found.' : 'Forbidden.');
}
if (! in_array($method, ['PATCH', 'DELETE'], true)) {
    http_response_code(405);
    exit('Unsupported management action.');
}

$audit = static function (PDO $db, string $action, string $type, int $id, array $old, array $new) use ($user): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $ip = null;
    }
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $agent = is_string($agent) && mb_check_encoding($agent, 'UTF-8') ? mb_substr($agent, 0, 1000, 'UTF-8') : '';
    $statement = $db->prepare('INSERT INTO admin_audit_logs
        (admin_id, action, subject_type, subject_id, old_values, new_values, ip_address, user_agent, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $statement->execute([
        (int) $user['id'],
        $action,
        $type,
        $id,
        json_encode($old, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        $ip,
        $agent,
    ]);
};

try {
    $db = database();
    $db->beginTransaction();

    if ($resource === 'reviews') {
        $select = $db->prepare('SELECT id, is_visible FROM lawyer_reviews WHERE id = ? FOR UPDATE');
        $select->execute([$recordId]);
        $review = $select->fetch(PDO::FETCH_ASSOC);
        if ($review === false) {
            $db->rollBack();
            http_response_code(404);
            exit('Review not found.');
        }

        if ($method === 'PATCH') {
            $visibility = $_POST['is_visible'] ?? null;
            if (! in_array((string) $visibility, ['0', '1'], true)) {
                $db->rollBack();
                http_response_code(422);
                exit('Invalid review visibility.');
            }
            $visible = (int) $visibility;
            $db->prepare('UPDATE lawyer_reviews SET is_visible = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$visible, $recordId]);
            $audit($db, $visible === 1 ? 'review_made_public' : 'review_hidden', 'App\\Models\\Review', $recordId,
                ['is_visible' => (int) $review['is_visible']], ['is_visible' => $visible]);
        } else {
            $db->prepare('DELETE FROM lawyer_reviews WHERE id = ?')->execute([$recordId]);
            $audit($db, 'review_deleted', 'App\\Models\\Review', $recordId,
                ['is_visible' => (int) $review['is_visible']], []);
        }
    } else {
        $select = $db->prepare('SELECT id, status FROM contact_messages WHERE id = ? FOR UPDATE');
        $select->execute([$recordId]);
        $message = $select->fetch(PDO::FETCH_ASSOC);
        if ($message === false) {
            $db->rollBack();
            http_response_code(404);
            exit('Contact message not found.');
        }

        if ($method === 'PATCH') {
            $status = $_POST['status'] ?? null;
            if (! is_string($status) || ! in_array($status, ['new', 'read', 'closed'], true)) {
                $db->rollBack();
                http_response_code(422);
                exit('Invalid contact message status.');
            }
            $db->prepare('UPDATE contact_messages SET status = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$status, $recordId]);
            $audit($db, 'contact_message_status_changed', 'ContactMessage', $recordId,
                ['status' => $message['status']], ['status' => $status]);
        } else {
            $db->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$recordId]);
            $audit($db, 'contact_message_deleted', 'ContactMessage', $recordId,
                ['status' => $message['status']], []);
        }
    }

    $db->commit();
    $_SESSION['status'] = $method === 'DELETE'
        ? ($resource === 'reviews' ? adminT('flash.review_deleted') : adminT('flash.contact_message_deleted'))
        : ($resource === 'reviews' ? adminT('flash.review_visibility_updated') : adminT('flash.contact_message_updated'));
    header('Location: '.url('/admin/'.$section), true, 303);
    exit;
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Administrator content update failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The record could not be updated.');
}
