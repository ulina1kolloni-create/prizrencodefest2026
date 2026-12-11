<?php

declare(strict_types=1);

$resource = $matches[1];
$recordId = isset($matches[2]) ? filter_var($matches[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
$method = $_POST['_method'] ?? 'POST';
$permission = $resource === 'clients' ? 'clients' : 'appointments';

if (! Authentication::hasAdminPermission($user, $permission)) {
    http_response_code(403);
    exit('Forbidden.');
}

$fail = static function (int $status, string $message) use (&$db): never {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code($status);
    exit($message);
};
$text = static function (string $key, int $maximum, bool $required = false) use ($fail): string {
    $value = $_POST[$key] ?? '';
    if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
        $fail(422, 'Invalid '.$key.'.');
    }
    $value = trim($value);
    if (($required && $value === '') || mb_strlen($value, 'UTF-8') > $maximum) {
        $fail(422, 'Invalid '.$key.'.');
    }
    return $value;
};
$audit = static function (string $action, string $type, int $id, array $old, array $new) use (&$db, $user): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $ip = null;
    }
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $agent = is_string($agent) && mb_check_encoding($agent, 'UTF-8') ? mb_substr($agent, 0, 1000, 'UTF-8') : '';
    $insert = $db->prepare('INSERT INTO admin_audit_logs
        (admin_id, action, subject_type, subject_id, old_values, new_values, ip_address, user_agent, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $insert->execute([
        (int) $user['id'], $action, $type, $id,
        json_encode($old, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        $ip, $agent,
    ]);
};
$redirect = static function (string $section, string $message): never {
    $_SESSION['status'] = $message;
    header('Location: '.url('/admin/'.$section), true, 303);
    exit;
};

if (($recordId === null && $method !== 'POST') || ($recordId !== null && ! in_array($method, ['PUT', 'DELETE', 'PATCH'], true))) {
    http_response_code(405);
    exit('Unsupported management action.');
}

try {
    $db = database();
    $db->beginTransaction();

    if ($resource === 'clients' && $recordId === null) {
        $name = $text('name', 120, true);
        $email = $text('email', 255, true);
        $phone = $text('phone', 40) ?: null;
        $city = $text('city', 100) ?: null;
        $password = $_POST['password'] ?? null;
        $confirmation = $_POST['password_confirmation'] ?? null;
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_string($password) || strlen($password) < 12
            || str_contains($password, "\0") || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $fail(422, 'Invalid client account details.');
        }
        $insert = $db->prepare('INSERT INTO users (name, email, role, password, phone, city, is_active, created_at, updated_at)
            VALUES (?, ?, \'client\', ?, ?, ?, 1, NOW(), NOW())');
        $insert->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $phone, $city]);
        $id = (int) $db->lastInsertId();
        $audit('client_created', 'App\\Models\\User', $id, [], ['name' => $name, 'email' => $email]);
        $db->commit();
        $redirect('clients', 'Client account created.');
    }

    if ($resource === 'clients' && $method === 'PUT') {
        $name = $text('name', 120, true);
        $email = $text('email', 255, true);
        $phone = $text('phone', 40) ?: null;
        $city = $text('city', 100) ?: null;
        $active = $_POST['is_active'] ?? null;
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! in_array((string) $active, ['0', '1'], true)) {
            $fail(422, 'Invalid client account details.');
        }
        $select = $db->prepare('SELECT id, name, email, phone, city, is_active FROM users
            WHERE id = ? AND role = \'client\' AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $old = $select->fetch(PDO::FETCH_ASSOC);
        if ($old === false) {
            $fail(404, 'Client account not found.');
        }
        $update = $db->prepare('UPDATE users SET name = ?, email = ?, phone = ?, city = ?, is_active = ?, updated_at = NOW()
            WHERE id = ? AND role = \'client\' AND deleted_at IS NULL');
        $update->execute([$name, $email, $phone, $city, (int) $active, $recordId]);
        $audit('client_updated', 'App\\Models\\User', $recordId, $old, [
            'name' => $name, 'email' => $email, 'phone' => $phone, 'city' => $city, 'is_active' => (int) $active,
        ]);
        $db->commit();
        $redirect('clients', 'Client account updated.');
    }

    if ($resource === 'clients' && $method === 'DELETE') {
        $select = $db->prepare('SELECT id, name, email, is_active FROM users
            WHERE id = ? AND role = \'client\' AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $old = $select->fetch(PDO::FETCH_ASSOC);
        if ($old === false) {
            $fail(404, 'Client account not found.');
        }
        $db->prepare('UPDATE users SET is_active = 0, deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND role = \'client\'')
            ->execute([$recordId]);
        $audit('client_soft_deleted', 'App\\Models\\User', $recordId, $old, ['is_active' => 0, 'deleted_at' => gmdate(DATE_ATOM)]);
        $db->commit();
        $redirect('clients', 'Client account deactivated.');
    }

    if ($resource === 'appointments' && $method === 'PATCH') {
        $status = $_POST['status'] ?? null;
        $appointmentAt = $text('appointment_at', 16);
        if (! is_string($status) || ! in_array($status, ['pending', 'accepted', 'completed', 'declined', 'cancelled'], true)) {
            $fail(422, 'Invalid appointment status.');
        }
        $storedDate = null;
        if ($appointmentAt !== '') {
            $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $appointmentAt);
            if ($parsedDate === false || $parsedDate->format('Y-m-d\TH:i') !== $appointmentAt) {
                $fail(422, 'Invalid appointment time.');
            }
            $storedDate = $parsedDate->format('Y-m-d H:i:s');
        }
        $select = $db->prepare('SELECT id, appointment_at, status FROM consultation_requests WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $old = $select->fetch(PDO::FETCH_ASSOC);
        if ($old === false) {
            $fail(404, 'Appointment not found.');
        }
        $db->prepare('UPDATE consultation_requests SET appointment_at = ?, status = ?, updated_at = NOW()
            WHERE id = ? AND deleted_at IS NULL')->execute([$storedDate, $status, $recordId]);
        $audit('appointment_updated', 'App\\Models\\ConsultationRequest', $recordId, $old, [
            'appointment_at' => $storedDate, 'status' => $status,
        ]);
        $db->commit();
        $redirect('appointments', 'Appointment updated.');
    }

    if ($resource === 'appointments' && $method === 'DELETE') {
        $select = $db->prepare('SELECT id, status FROM consultation_requests WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $old = $select->fetch(PDO::FETCH_ASSOC);
        if ($old === false) {
            $fail(404, 'Appointment not found.');
        }
        $db->prepare('UPDATE consultation_requests SET deleted_at = NOW(), updated_at = NOW() WHERE id = ?')
            ->execute([$recordId]);
        $audit('appointment_soft_deleted', 'App\\Models\\ConsultationRequest', $recordId, $old, ['deleted_at' => gmdate(DATE_ATOM)]);
        $db->commit();
        $redirect('appointments', 'Appointment archived.');
    }

    $fail(405, 'Unsupported management action.');
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if (($exception->errorInfo[1] ?? null) === 1062) {
        http_response_code(409);
        exit('Email address is already in use.');
    }
    error_log('Administrator record action failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The requested change could not be saved.');
}
