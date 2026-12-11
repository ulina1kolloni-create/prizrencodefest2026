<?php

declare(strict_types=1);

$errors = [];
$old = [
    'name' => $user['name'],
    'email' => $user['email'],
    'phone' => '',
    'city' => '',
];

try {
    $db = database();
    $profileQuery = $db->prepare('SELECT phone, city FROM users WHERE id = ? AND role = \'client\' AND is_active = 1 AND deleted_at IS NULL');
    $profileQuery->execute([$user['id']]);
    $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);
    if ($profile === false) {
        http_response_code(403);
        exit('The account is no longer available.');
    }
    $old['phone'] = $profile['phone'] ?? '';
    $old['city'] = $profile['city'] ?? '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $validation = require __DIR__.'/lang/'.$locale.'/validation.php';
        foreach (['name' => 120, 'email' => 255, 'phone' => 40, 'city' => 100] as $field => $maximum) {
            $value = $_POST[$field] ?? '';
            if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
                $errors[$field] = str_replace(':attribute', $validation['attributes'][$field] ?? $field, $validation['string']);
                $old[$field] = '';
                continue;
            }
            $old[$field] = trim($value);
            if ($field === 'name' && $old[$field] === '') {
                $errors[$field] = str_replace(':attribute', $validation['attributes'][$field] ?? $field, $validation['required']);
            } elseif ($field === 'email' && ($old[$field] === '' || filter_var($old[$field], FILTER_VALIDATE_EMAIL) === false)) {
                $errors[$field] = str_replace(':attribute', $validation['attributes'][$field] ?? $field, $validation['email']);
            } elseif (mb_strlen($old[$field], 'UTF-8') > $maximum) {
                $errors[$field] = strtr($validation['max']['string'], [
                    ':attribute' => $validation['attributes'][$field] ?? $field,
                    ':max' => (string) $maximum,
                ]);
            }
        }

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmation = $_POST['new_password_confirmation'] ?? '';
        if (! is_string($currentPassword) || ! is_string($newPassword) || ! is_string($confirmation)
            || ! mb_check_encoding($newPassword, 'UTF-8') || str_contains($newPassword, "\0")) {
            $errors['new_password'] = str_replace(':attribute', $validation['attributes']['password'] ?? 'password', $validation['string']);
            $currentPassword = '';
            $newPassword = '';
            $confirmation = '';
        } elseif ($newPassword !== '') {
            if ($currentPassword === '') {
                $errors['current_password'] = str_replace(':attribute', t('ui.current_password'), $validation['required']);
            }
            if (mb_strlen($newPassword, 'UTF-8') < 8) {
                $errors['new_password'] = strtr($validation['min']['string'], [
                    ':attribute' => $validation['attributes']['password'] ?? 'password',
                    ':min' => '8',
                ]);
            } elseif ($confirmation !== $newPassword) {
                $errors['new_password'] = str_replace(':attribute', $validation['attributes']['password'] ?? 'password', $validation['confirmed']);
            } elseif (strlen($newPassword) > 72 && ! defined('PASSWORD_ARGON2ID')) {
                $errors['new_password'] = t('ui.password_too_long');
            }
        }

        if ($errors === []) {
            $accountQuery = $db->prepare('SELECT password FROM users WHERE id = ? AND role = \'client\' AND is_active = 1 AND deleted_at IS NULL');
            $accountQuery->execute([$user['id']]);
            $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
            if ($account === false) {
                http_response_code(403);
                exit('The account is no longer available.');
            }
            if ($newPassword !== '' && ! password_verify($currentPassword, $account['password'])) {
                $errors['current_password'] = t('ui.current_password_invalid');
            }

            $duplicate = $db->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
            $duplicate->execute([$old['email'], $user['id']]);
            if ($duplicate->fetchColumn() !== false) {
                $errors['email'] = str_replace(':attribute', $validation['attributes']['email'] ?? 'email', $validation['unique']);
            }
        }

        if ($errors === []) {
            $passwordHash = $account['password'];
            if ($newPassword !== '') {
                $algorithm = strlen($newPassword) > 72 ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                $passwordHash = $algorithm === PASSWORD_BCRYPT
                    ? password_hash($newPassword, $algorithm, ['cost' => 12])
                    : password_hash($newPassword, $algorithm);
                if (! is_string($passwordHash)) {
                    throw new RuntimeException('The password could not be secured.');
                }
            }

            $db->beginTransaction();
            $update = $db->prepare('UPDATE users SET name = ?, email = ?, phone = ?, city = ?, password = ?,
                auth_version = CASE WHEN ? = 1 THEN auth_version + 1 ELSE auth_version END,
                remember_token = CASE WHEN ? = 1 THEN NULL ELSE remember_token END, updated_at = NOW()
                WHERE id = ? AND role = \'client\' AND is_active = 1 AND deleted_at IS NULL');
            $passwordChanged = $newPassword !== '' ? 1 : 0;
            $update->execute([
                $old['name'],
                $old['email'],
                $old['phone'] !== '' ? $old['phone'] : null,
                $old['city'] !== '' ? $old['city'] : null,
                $passwordHash,
                $passwordChanged,
                $passwordChanged,
                $user['id'],
            ]);
            $db->commit();
            if ($passwordChanged === 1) {
                $_SESSION['auth_version'] = (int) $user['auth_version'] + 1;
            }
            $_SESSION['status'] = t('ui.settings_saved');
            header('Location: '.url('/profile'), true, 303);
            exit;
        }
    }
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($exception->getCode() === '23000' && isset($validation)) {
        $errors['email'] = str_replace(':attribute', $validation['attributes']['email'] ?? 'email', $validation['unique']);
    } else {
        error_log('Client profile update failed (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('The account profile could not be saved.');
    }
}

$title = t('profile').' — '.t('brand');
require __DIR__.'/views/client-profile.php';
