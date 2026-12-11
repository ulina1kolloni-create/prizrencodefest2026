<?php

declare(strict_types=1);

$errors = [];
$old = ['name' => $user['name'], 'email' => $user['email']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $validation = require __DIR__.'/lang/'.$locale.'/validation.php';
    $name = $_POST['name'] ?? null;
    $email = $_POST['email'] ?? null;
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $passwordConfirmation = $_POST['new_password_confirmation'] ?? '';

    $old['name'] = is_string($name) && mb_check_encoding($name, 'UTF-8') ? trim($name) : '';
    $old['email'] = is_string($email) && mb_check_encoding($email, 'UTF-8') ? trim($email) : '';
    $attribute = static fn (string $field): string => $validation['attributes'][$field] ?? $field;

    if (! is_string($name) || ! mb_check_encoding($name, 'UTF-8')) {
        $errors['name'] = str_replace(':attribute', $attribute('name'), $validation['string']);
    } elseif (trim($name) === '') {
        $errors['name'] = str_replace(':attribute', $attribute('name'), $validation['required']);
    } elseif (mb_strlen(trim($name), 'UTF-8') > 120) {
        $errors['name'] = strtr($validation['max']['string'], [':attribute' => $attribute('name'), ':max' => '120']);
    }

    if (! is_string($email) || ! mb_check_encoding($email, 'UTF-8')) {
        $errors['email'] = str_replace(':attribute', $attribute('email'), $validation['string']);
    } elseif (trim($email) === '') {
        $errors['email'] = str_replace(':attribute', $attribute('email'), $validation['required']);
    } elseif (mb_strlen(trim($email), 'UTF-8') > 255 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = mb_strlen(trim($email), 'UTF-8') > 255
            ? strtr($validation['max']['string'], [':attribute' => $attribute('email'), ':max' => '255'])
            : str_replace(':attribute', $attribute('email'), $validation['email']);
    }

    if (! is_string($currentPassword) || ! is_string($newPassword) || ! is_string($passwordConfirmation)) {
        $errors['new_password'] = str_replace(':attribute', $attribute('password'), $validation['string']);
        $currentPassword = '';
        $newPassword = '';
        $passwordConfirmation = '';
    } elseif ($newPassword !== '') {
        if ($currentPassword === '') {
            $errors['current_password'] = str_replace(':attribute', t('ui.current_password'), $validation['required']);
        }
        if (mb_strlen($newPassword, 'UTF-8') < 8) {
            $errors['new_password'] = strtr($validation['min']['string'], [':attribute' => $attribute('password'), ':min' => '8']);
        } elseif ($passwordConfirmation !== $newPassword) {
            $errors['new_password'] = str_replace(':attribute', $attribute('password'), $validation['confirmed']);
        }
    }

    try {
        $db = database();
        $accountQuery = $db->prepare('SELECT password FROM users WHERE id = ? AND role = ? AND is_active = 1 AND deleted_at IS NULL');
        $accountQuery->execute([$user['id'], 'lawyer']);
        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
        if ($account === false) {
            http_response_code(403);
            exit('The account is no longer available.');
        }

        if ($currentPassword !== '' && ! password_verify($currentPassword, $account['password'])) {
            $errors['current_password'] = t('ui.current_password_invalid');
        }

        if (! isset($errors['email']) && $old['email'] !== '') {
            $duplicate = $db->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
            $duplicate->execute([$old['email'], $user['id']]);
            if ($duplicate->fetchColumn() !== false) {
                $errors['email'] = str_replace(':attribute', $attribute('email'), $validation['unique']);
            }
        }

        if ($errors === []) {
            $passwordHash = $newPassword === ''
                ? $account['password']
                : password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
            if (! is_string($passwordHash)) {
                throw new RuntimeException('The password could not be secured.');
            }

            $db->beginTransaction();
            $update = $db->prepare('UPDATE users SET name = ?, email = ?, password = ?,
                auth_version = CASE WHEN ? = 1 THEN auth_version + 1 ELSE auth_version END,
                remember_token = CASE WHEN ? = 1 THEN NULL ELSE remember_token END, updated_at = NOW()
                WHERE id = ? AND role = ? AND is_active = 1 AND deleted_at IS NULL');
            $passwordChanged = $newPassword !== '' ? 1 : 0;
            $update->execute([
                $old['name'],
                $old['email'],
                $passwordHash,
                $passwordChanged,
                $passwordChanged,
                $user['id'],
                'lawyer',
            ]);
            $db->commit();
            if ($passwordChanged === 1) {
                $_SESSION['auth_version'] = (int) $user['auth_version'] + 1;
            }

            $_SESSION['status'] = t('ui.settings_saved');
            header('Location: '.url('/lawyer/settings'), true, 303);
            exit;
        }
    } catch (PDOException $exception) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Lawyer settings update failed (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('The account settings could not be saved.');
    }

    $_SESSION['settings_errors'] = $errors;
    $_SESSION['settings_old'] = $old;
    header('Location: '.url('/lawyer/settings'), true, 303);
    exit;
}

$errors = $_SESSION['settings_errors'] ?? [];
$old = $_SESSION['settings_old'] ?? $old;
unset($_SESSION['settings_errors'], $_SESSION['settings_old']);
$title = t('lawyer_nav.settings').' — '.t('brand');
require __DIR__.'/views/lawyer-settings.php';
