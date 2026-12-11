<?php

declare(strict_types=1);

if ($path === '/logout') {
    if ($user === null) {
        header('Location: '.url('/login'), true, 303);
        exit;
    }
    try {
        $sessions->logout();
    } catch (PDOException $exception) {
        error_log('Logout database error (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('Logout is currently unavailable.');
    }
    header('Location: '.url('/'), true, 303);
    exit;
}

if ($user !== null) {
    header('Location: '.url('/'), true, 303);
    exit;
}

$validation = require __DIR__.'/lang/'.$locale.'/validation.php';
$input = [];
foreach (['name', 'email', 'role', 'password', 'password_confirmation'] as $field) {
    $input[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
}
$input['name'] = trim($input['name']);
$input['email'] = trim($input['email']);
$errors = [];
$message = static function (string $rule, string $field, ?int $limit = null) use ($validation): string {
    $text = $limit === null ? $validation[$rule] : $validation[$rule]['string'];

    return str_replace([':attribute', ':min', ':max'], [$validation['attributes'][$field] ?? $field, (string) $limit, (string) $limit], $text);
};

if ($path === '/register' && ($input['name'] === '' || ! mb_check_encoding($input['name'], 'UTF-8') || mb_strlen($input['name'], 'UTF-8') > 120)) {
    $errors['name'] = $input['name'] === '' ? $message('required', 'name') : $message('max', 'name', 120);
}
if ($input['email'] === '' || strlen($input['email']) > 255 || ! filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = $input['email'] === '' ? $message('required', 'email') : $message('email', 'email');
}
if (! in_array($input['role'], $path === '/register' ? ['client', 'lawyer'] : ['', 'client', 'lawyer', 'administrator'], true)) {
    $errors['role'] = $message('in', 'role');
}
if ($input['password'] === '' || ! mb_check_encoding($input['password'], 'UTF-8') || str_contains($input['password'], "\0")) {
    $errors['password'] = $message('required', 'password');
} elseif ($path === '/register' && mb_strlen($input['password'], 'UTF-8') < 8) {
    $errors['password'] = $message('min', 'password', 8);
} elseif ($path === '/register' && $input['password'] !== $input['password_confirmation']) {
    $errors['password'] = $message('confirmed', 'password');
}

$returnTo = $path === '/register'
    ? '/register/'.(in_array($input['role'], ['client', 'lawyer'], true) ? $input['role'] : 'client')
    : ($input['role'] === 'administrator' ? '/admin/sign-in' : '/login');

try {
    $db = database();
    $now = time();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $increment = static function (string $key, int $seconds) use ($db, $now): int {
        $limit = $db->prepare('INSERT INTO request_limits (limiter_key, attempts, window_start) VALUES (?, LAST_INSERT_ID(1), ?) ON DUPLICATE KEY UPDATE attempts = LAST_INSERT_ID(IF(window_start <= ?, 1, attempts + 1)), window_start = IF(window_start <= ?, ?, window_start)');
        $limit->execute([$key, $now, $now - $seconds, $now - $seconds, $now]);

        return (int) $db->lastInsertId();
    };
    if ($increment(hash('sha256', 'auth:'.$ip), 60) > 6) {
        http_response_code(429);
        header('Retry-After: 60');
        exit('Too many requests. Please try again later.');
    }
    if ($errors === []) {
        if ($path === '/register') {
            $user = $sessions->register($input['name'], $input['email'], $input['role'], $input['password'], $input['password_confirmation']);
        } else {
            $user = $sessions->login($input['email'], $input['password'], $input['role'] === '' ? null : $input['role'], in_array($_POST['remember'] ?? null, ['on', '1', 'true', 'yes'], true));
            $alertKey = hash('sha256', 'failed-login-alert:'.$ip);
            if ($user === null) {
                $errors['email'] = $locale === 'sq' ? 'Email-i ose fjalëkalimi nuk është i saktë.' : 'The email or password is incorrect.';
                if ($increment($alertKey, 600) === 5) {
                    (new Authentication($db))->notifyAdministrators(
                        ['reports'],
                        'Suspicious sign-in activity',
                        'Repeated unsuccessful sign-ins exceeded the alert threshold. Review access and audit activity.',
                    );
                }
            } else {
                $clear = $db->prepare('DELETE FROM request_limits WHERE limiter_key = ?');
                $clear->execute([$alertKey]);
            }
        }
    }
} catch (PDOException $exception) {
    if ($path === '/register' && ($exception->errorInfo[1] ?? null) === 1062) {
        $errors['email'] = $message('unique', 'email');
    } else {
        error_log('Authentication database error (SQLSTATE '.$exception->getCode().').');
        http_response_code(503);
        exit('Authentication is currently unavailable.');
    }
}

if ($errors !== []) {
    $_SESSION['auth_errors'] = $errors;
    $_SESSION['auth_old'] = [
        'name' => mb_substr($input['name'], 0, 120, 'UTF-8'),
        'email' => mb_substr($input['email'], 0, 255, 'UTF-8'),
        'role' => $input['role'],
    ];
    header('Location: '.url($returnTo), true, 303);
    exit;
}

$destination = match ($user['role']) {
    'super_admin', 'admin', 'moderator' => '/admin',
    'lawyer' => $path === '/register' ? '/lawyer/profile/edit' : '/lawyer/dashboard',
    default => '/dashboard',
};
if (isset($_SESSION['intended']) && is_string($_SESSION['intended'])
    && preg_match('~\A/(?!/)[^\r\n]*\z~', $_SESSION['intended'])) {
    $destination = $_SESSION['intended'];
}
unset($_SESSION['intended']);
header('Location: '.url($destination), true, 303);
