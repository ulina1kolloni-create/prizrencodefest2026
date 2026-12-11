<?php

declare(strict_types=1);

$route = $path;
$method = $_POST['_method'] ?? 'POST';
$resource = null;
$recordId = null;
foreach (['lawyers', 'specializations', 'administrators'] as $candidate) {
    if ($candidate === 'administrators'
        && preg_match('~\A/admin/administrators/([1-9][0-9]{0,17})/status\z~', $route, $routeMatch)) {
        $resource = $candidate;
        $recordId = filter_var($routeMatch[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        break;
    }
    if (preg_match('~\A/admin/'.$candidate.'(?:/([1-9][0-9]{0,17}))?\z~', $route, $routeMatch)) {
        $resource = $candidate;
        $recordId = isset($routeMatch[1]) ? filter_var($routeMatch[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
        break;
    }
}
if ($resource === null || ! in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
    http_response_code(404);
    exit('Not found.');
}
if ($resource === 'administrators') {
    if ($user['role'] !== 'super_admin') {
        http_response_code(403);
        exit('Forbidden.');
    }
} elseif (! Authentication::hasAdminPermission($user, $resource)) {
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
$email = static function () use ($text, $fail): string {
    $value = $text('email', 255, true);
    if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        $fail(422, 'Invalid email address.');
    }

    return $value;
};
$integer = static function (string $key, int $minimum, int $maximum, bool $required = true) use ($fail): ?int {
    $value = $_POST[$key] ?? null;
    if (($value === null || $value === '') && ! $required) {
        return null;
    }
    if (! is_string($value) && ! is_int($value)) {
        $fail(422, 'Invalid '.$key.'.');
    }
    $result = filter_var($value, FILTER_VALIDATE_INT);
    if ($result === false || $result < $minimum || $result > $maximum) {
        $fail(422, 'Invalid '.$key.'.');
    }

    return $result;
};
$choice = static function (string $key, array $choices) use ($fail): string {
    $value = $_POST[$key] ?? null;
    if (! is_string($value) || ! in_array($value, $choices, true)) {
        $fail(422, 'Invalid '.$key.'.');
    }

    return $value;
};
$slug = static function (string $table, string $name, ?int $ignoreId = null) use (&$db): string {
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $base = $base === '' ? 'record' : $base;
    $candidate = $base;
    $suffix = 2;
    $query = $db->prepare('SELECT 1 FROM '.$table.' WHERE slug = ?'.($ignoreId === null ? '' : ' AND id <> ?').' LIMIT 1');
    do {
        $query->execute($ignoreId === null ? [$candidate] : [$candidate, $ignoreId]);
        if ($query->fetchColumn() === false) {
            return $candidate;
        }
        $candidate = $base.'-'.$suffix++;
    } while ($suffix < 10000);

    throw new RuntimeException('Unable to generate a unique record URL.');
};
$audit = static function (string $action, string $subjectType, int $subjectId, array $old, array $new) use (&$db, $user): void {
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
        (int) $user['id'], $action, $subjectType, $subjectId,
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

try {
    $db = database();
    $db->beginTransaction();

    if ($resource === 'lawyers' && $recordId === null && $method === 'POST') {
        $name = $text('name', 120, true);
        $emailAddress = $email();
        $phone = $text('phone', 40) ?: null;
        $city = $text('city', 100, true);
        $password = $_POST['password'] ?? null;
        $confirmation = $_POST['password_confirmation'] ?? null;
        if (! is_string($password) || ! mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12
            || str_contains($password, "\0") || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $fail(422, 'Invalid initial password.');
        }
        $title = $text('title', 120, true);
        $specialization = $text('specialization', 100, true);
        $experience = $integer('years_experience', 0, 60);
        $languagesText = $text('languages', 200, true);
        $languages = array_values(array_unique(array_filter(array_map('trim', explode(',', $languagesText)), static fn (string $item): bool => $item !== '')));
        if ($languages === []) {
            $fail(422, 'Enter at least one language.');
        }
        $summary = $text('summary', 1000, true);
        $biography = $text('biography', 10000, true);
        $qualifications = $text('qualifications', 5000) ?: null;
        $education = $text('education', 255) ?: null;
        $fee = $integer('consultation_fee', 0, 1000000, false);
        $verification = $choice('verification_status', ['pending', 'approved', 'rejected', 'documents_requested']);
        if ($verification !== 'pending' && ! Authentication::hasAdminPermission($user, 'verifications')) {
            $fail(403, 'Verification permission required.');
        }
        $account = $choice('account_status', ['active', 'inactive', 'suspended']);
        $featured = in_array($_POST['is_featured'] ?? null, ['1', 'on', 'true'], true) ? 1 : 0;
        $category = $db->prepare('SELECT 1 FROM specializations WHERE name = ? LIMIT 1');
        $category->execute([$specialization]);
        if ($category->fetchColumn() === false) {
            $fail(422, 'Choose an existing specialization.');
        }

        $insertUser = $db->prepare('INSERT INTO users
            (name, email, phone, city, role, password, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, \'lawyer\', ?, ?, NOW(), NOW())');
        $insertUser->execute([$name, $emailAddress, $phone, $city, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $account === 'active' ? 1 : 0]);
        $linkedUserId = (int) $db->lastInsertId();
        $insertLawyer = $db->prepare('INSERT INTO lawyers
            (user_id, slug, name, title, specialization, city, years_experience, languages, summary, biography,
             qualifications, education, email, phone, consultation_fee, is_demo, verified_at,
             verification_status, account_status, is_featured, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, IF(? = \'approved\', NOW(), NULL), ?, ?, ?, NOW(), NOW())');
        $insertLawyer->execute([
            $linkedUserId, $slug('lawyers', $name), $name, $title, $specialization, $city, $experience,
            json_encode($languages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $summary, $biography,
            $qualifications, $education, $emailAddress, $phone, $fee, $verification, $verification, $account, $featured,
        ]);
        $lawyerId = (int) $db->lastInsertId();
        $audit('lawyer_created', 'App\\Models\\Lawyer', $lawyerId, [], [
            'user_id' => $linkedUserId, 'name' => $name, 'email' => $emailAddress, 'specialization' => $specialization,
        ]);
        $db->commit();
        $redirect('lawyers', 'Lawyer account and profile created.');
    }

    if ($resource === 'lawyers' && $recordId !== null && $method === 'PUT') {
        $select = $db->prepare('SELECT l.*, u.email AS user_email FROM lawyers l
            LEFT JOIN users u ON u.id = l.user_id WHERE l.id = ? AND l.is_demo = 0 AND l.deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $lawyer = $select->fetch(PDO::FETCH_ASSOC);
        if ($lawyer === false || $lawyer['user_id'] === null) {
            $fail($lawyer === false ? 404 : 409, 'This lawyer profile cannot be managed.');
        }
        $name = $text('name', 120, true);
        $emailAddress = $email();
        $phone = $text('phone', 40) ?: null;
        $city = $text('city', 100, true);
        $title = $text('title', 120, true);
        $specialization = $text('specialization', 100, true);
        $experience = $integer('years_experience', 0, 60);
        $languagesText = $text('languages', 200, true);
        $languages = array_values(array_unique(array_filter(array_map('trim', explode(',', $languagesText)), static fn (string $item): bool => $item !== '')));
        if ($languages === []) {
            $fail(422, 'Enter at least one language.');
        }
        $summary = $text('summary', 1000, true);
        $biography = $text('biography', 10000, true);
        $qualifications = $text('qualifications', 5000) ?: null;
        $education = $text('education', 255) ?: null;
        $fee = $integer('consultation_fee', 0, 1000000, false);
        $account = $choice('account_status', ['active', 'inactive', 'suspended']);
        $featured = in_array($_POST['is_featured'] ?? null, ['1', 'on', 'true'], true) ? 1 : 0;
        $category = $db->prepare('SELECT 1 FROM specializations WHERE name = ? LIMIT 1');
        $category->execute([$specialization]);
        if ($category->fetchColumn() === false) {
            $fail(422, 'Choose an existing specialization.');
        }
        $unique = $db->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
        $unique->execute([$emailAddress, (int) $lawyer['user_id']]);
        if ($unique->fetchColumn() !== false) {
            $fail(409, 'Email address is already in use.');
        }
        $old = [
            'name' => $lawyer['name'], 'email' => $lawyer['user_email'], 'city' => $lawyer['city'],
            'specialization' => $lawyer['specialization'], 'account_status' => $lawyer['account_status'],
        ];
        $updateUser = $db->prepare('UPDATE users SET name = ?, email = ?, phone = ?, city = ?, is_active = ?, updated_at = NOW()
            WHERE id = ? AND role = \'lawyer\' AND deleted_at IS NULL');
        $updateUser->execute([$name, $emailAddress, $phone, $city, $account === 'active' ? 1 : 0, (int) $lawyer['user_id']]);
        $updateLawyer = $db->prepare('UPDATE lawyers SET name = ?, title = ?, specialization = ?, city = ?, years_experience = ?,
            languages = ?, summary = ?, biography = ?, qualifications = ?, education = ?, email = ?, phone = ?,
            consultation_fee = ?, account_status = ?, is_featured = ?, updated_at = NOW() WHERE id = ? AND user_id = ?');
        $updateLawyer->execute([
            $name, $title, $specialization, $city, $experience, json_encode($languages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $summary, $biography, $qualifications, $education, $emailAddress, $phone, $fee, $account, $featured, $recordId, (int) $lawyer['user_id'],
        ]);
        $audit('lawyer_updated', 'App\\Models\\Lawyer', $recordId, $old, [
            'name' => $name, 'email' => $emailAddress, 'city' => $city, 'specialization' => $specialization, 'account_status' => $account,
        ]);
        $db->commit();
        $redirect('lawyers', 'Lawyer profile updated.');
    }

    if ($resource === 'lawyers' && $recordId !== null && $method === 'DELETE') {
        $select = $db->prepare('SELECT id, user_id FROM lawyers WHERE id = ? AND is_demo = 0 AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $lawyer = $select->fetch(PDO::FETCH_ASSOC);
        if ($lawyer === false) {
            $fail(404, 'Lawyer profile not found.');
        }
        if ($lawyer['user_id'] !== null) {
            $db->prepare('UPDATE users SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND deleted_at IS NULL')
                ->execute([(int) $lawyer['user_id']]);
        }
        $db->prepare('UPDATE lawyers SET deleted_at = NOW(), updated_at = NOW() WHERE id = ?')->execute([$recordId]);
        $audit('lawyer_soft_deleted', 'App\\Models\\Lawyer', $recordId, ['deleted_at' => null], ['deleted_at' => gmdate(DATE_ATOM)]);
        $db->commit();
        $redirect('lawyers', 'Lawyer account deactivated and records retained.');
    }

    if ($resource === 'specializations' && $recordId === null && $method === 'POST') {
        $name = $text('name', 100, true);
        $description = $text('description', 1000) ?: null;
        $insert = $db->prepare('INSERT INTO specializations (name, slug, description, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())');
        $insert->execute([$name, $slug('specializations', $name), $description]);
        $specializationId = (int) $db->lastInsertId();
        $audit('specialization_created', 'App\\Models\\Specialization', $specializationId, [], ['name' => $name, 'description' => $description]);
        $db->commit();
        $redirect('specializations', 'Specialization created.');
    }

    if ($resource === 'specializations' && $recordId !== null && $method === 'PUT') {
        $select = $db->prepare('SELECT id, name, description FROM specializations WHERE id = ? FOR UPDATE');
        $select->execute([$recordId]);
        $specialization = $select->fetch(PDO::FETCH_ASSOC);
        if ($specialization === false) {
            $fail(404, 'Specialization not found.');
        }
        $name = $text('name', 100, true);
        $description = $text('description', 1000) ?: null;
        $db->prepare('UPDATE lawyers SET specialization = ?, updated_at = NOW() WHERE specialization = ?')
            ->execute([$name, $specialization['name']]);
        $db->prepare('UPDATE specializations SET name = ?, slug = ?, description = ?, updated_at = NOW() WHERE id = ?')
            ->execute([$name, $slug('specializations', $name, $recordId), $description, $recordId]);
        $audit('specialization_updated', 'App\\Models\\Specialization', $recordId, [
            'name' => $specialization['name'], 'description' => $specialization['description'],
        ], ['name' => $name, 'description' => $description]);
        $db->commit();
        $redirect('specializations', 'Specialization and linked lawyer profiles updated.');
    }

    if ($resource === 'specializations' && $recordId !== null && $method === 'DELETE') {
        $select = $db->prepare('SELECT id, name, description FROM specializations WHERE id = ? FOR UPDATE');
        $select->execute([$recordId]);
        $specialization = $select->fetch(PDO::FETCH_ASSOC);
        if ($specialization === false) {
            $fail(404, 'Specialization not found.');
        }
        $assigned = $db->prepare('SELECT 1 FROM lawyers WHERE specialization = ? LIMIT 1');
        $assigned->execute([$specialization['name']]);
        if ($assigned->fetchColumn() !== false) {
            $fail(409, 'A specialization assigned to a lawyer cannot be deleted.');
        }
        $db->prepare('DELETE FROM specializations WHERE id = ?')->execute([$recordId]);
        $audit('specialization_deleted', 'App\\Models\\Specialization', $recordId, [
            'name' => $specialization['name'], 'description' => $specialization['description'],
        ], []);
        $db->commit();
        $redirect('specializations', 'Specialization deleted.');
    }

    if ($resource === 'administrators' && $recordId === null && $method === 'POST') {
        $name = $text('name', 120, true);
        $emailAddress = $email();
        $role = $choice('role', ['admin', 'moderator']);
        $password = $_POST['password'] ?? null;
        $confirmation = $_POST['password_confirmation'] ?? null;
        if (! is_string($password) || ! mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12
            || str_contains($password, "\0") || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $fail(422, 'Invalid initial password.');
        }
        $allowed = ['dashboard', 'lawyers', 'clients', 'appointments', 'verifications', 'reviews', 'contact_messages', 'specializations', 'reports'];
        $granted = $_POST['admin_permissions'] ?? [];
        if (! is_array($granted) || array_filter($granted, static fn (mixed $item): bool => ! is_string($item) || ! in_array($item, $allowed, true)) !== []) {
            $fail(422, 'Invalid administrator permissions.');
        }
        $granted = $role === 'admin' ? array_values(array_unique($granted)) : [];
        $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, admin_permissions, created_at, updated_at)
            VALUES (?, ?, ?, ?, 1, ?, NOW(), NOW())');
        $insert->execute([$name, $emailAddress, $role, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), json_encode($granted, JSON_THROW_ON_ERROR)]);
        $administratorId = (int) $db->lastInsertId();
        $audit('administrator_created', 'App\\Models\\User', $administratorId, [], [
            'name' => $name, 'email' => $emailAddress, 'role' => $role, 'admin_permissions' => $granted,
        ]);
        $db->commit();
        $redirect('administrators', 'Administrator account created.');
    }

    if ($resource === 'administrators' && $recordId !== null && $method === 'PUT') {
        $select = $db->prepare('SELECT id, name, email, role, is_active, admin_permissions FROM users
            WHERE id = ? AND role IN (\'admin\', \'moderator\') AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $administrator = $select->fetch(PDO::FETCH_ASSOC);
        if ($administrator === false) {
            $fail(404, 'Administrator account not found.');
        }
        $name = $text('name', 120, true);
        $emailAddress = $email();
        $role = $choice('role', ['admin', 'moderator']);
        $active = $choice('is_active', ['0', '1']) === '1' ? 1 : 0;
        $allowed = ['dashboard', 'lawyers', 'clients', 'appointments', 'verifications', 'reviews', 'contact_messages', 'specializations', 'reports'];
        $granted = $_POST['admin_permissions'] ?? [];
        if (! is_array($granted) || array_filter($granted, static fn (mixed $item): bool => ! is_string($item) || ! in_array($item, $allowed, true)) !== []) {
            $fail(422, 'Invalid administrator permissions.');
        }
        $unique = $db->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
        $unique->execute([$emailAddress, $recordId]);
        if ($unique->fetchColumn() !== false) {
            $fail(409, 'Email address is already in use.');
        }
        $granted = $role === 'admin' ? array_values(array_unique($granted)) : [];
        $db->prepare('UPDATE users SET name = ?, email = ?, role = ?, is_active = ?, admin_permissions = ?, updated_at = NOW()
            WHERE id = ? AND role IN (\'admin\', \'moderator\')')->execute([
            $name, $emailAddress, $role, $active, json_encode($granted, JSON_THROW_ON_ERROR), $recordId,
        ]);
        $oldPermissions = $administrator['admin_permissions'] === null
            ? []
            : json_decode($administrator['admin_permissions'], true, 512, JSON_THROW_ON_ERROR);
        $audit('administrator_updated', 'App\\Models\\User', $recordId, [
            'name' => $administrator['name'], 'email' => $administrator['email'], 'role' => $administrator['role'],
            'is_active' => (int) $administrator['is_active'], 'admin_permissions' => $oldPermissions,
        ], [
            'name' => $name, 'email' => $emailAddress, 'role' => $role, 'is_active' => $active, 'admin_permissions' => $granted,
        ]);
        $db->commit();
        $redirect('administrators', 'Administrator role and permissions updated.');
    }

    if ($resource === 'administrators' && $recordId !== null && $method === 'PATCH'
        && preg_match('~\A/admin/administrators/[1-9][0-9]{0,17}/status\z~', $route)) {
        if ($recordId === (int) $user['id']) {
            $fail(409, 'You cannot deactivate your own administrator account.');
        }
        $select = $db->prepare('SELECT is_active FROM users WHERE id = ? AND role IN (\'admin\', \'moderator\') AND deleted_at IS NULL FOR UPDATE');
        $select->execute([$recordId]);
        $active = $select->fetchColumn();
        if ($active === false) {
            $fail(404, 'Administrator account not found.');
        }
        $newActive = (int) $active === 1 ? 0 : 1;
        $db->prepare('UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?')->execute([$newActive, $recordId]);
        $audit('administrator_status_changed', 'App\\Models\\User', $recordId, ['is_active' => (int) $active], ['is_active' => $newActive]);
        $db->commit();
        $redirect('administrators', 'Administrator access updated.');
    }

    $fail(405, 'Unsupported management action.');
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if (($exception->errorInfo[1] ?? null) === 1062) {
        http_response_code(409);
        exit('A record with the same unique value already exists.');
    }
    error_log('Administrator management action failed (SQLSTATE '.$exception->getCode().').');
    http_response_code(503);
    exit('The requested change could not be saved.');
}
