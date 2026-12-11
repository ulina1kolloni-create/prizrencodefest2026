<?php

declare(strict_types=1);

require dirname(__DIR__).'/app/Authentication.php';
require dirname(__DIR__).'/app/SessionAuthentication.php';
SessionAuthentication::start('');
$config = (require dirname(__DIR__).'/config.php')['database'];
if ($config['host'] !== '127.0.0.1' || (string) $config['port'] !== '3306' || $config['name'] !== 'counsel_php') {
    throw new RuntimeException('Authentication tests require the isolated local counsel_php database.');
}
$db = new PDO(
    'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['name'].';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

function expect(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$db->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(8));
    $insert = $db->prepare('INSERT INTO users (name, email, role, password, is_active, admin_permissions, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $hash = password_hash('Synthetic test password', PASSWORD_BCRYPT, ['cost' => 12]);
    $admins = [];
    foreach ([
        ['super_admin', 1, null],
        ['admin', 1, json_encode(['lawyers'], JSON_THROW_ON_ERROR)],
        ['moderator', 1, null],
        ['super_admin', 0, null],
    ] as $index => [$role, $active, $permissions]) {
        $insert->execute(['Test administrator', 'auth-admin-'.$suffix.'-'.$index.'@example.invalid', $role, $hash, $active, $permissions]);
        $admins[] = (int) $db->lastInsertId();
    }

    $auth = new Authentication($db);
    $legacyAdmin = $auth->authenticate('auth-admin-'.$suffix.'-0@example.invalid', 'Synthetic test password', 'administrator');
    expect($legacyAdmin !== null && (int) $legacyAdmin['id'] === $admins[0], 'Existing bcrypt administrator could not sign in.');
    expect(! array_key_exists('password', $legacyAdmin), 'Sign-in exposed a password hash.');
    expect($auth->authenticate('auth-admin-'.$suffix.'-0@example.invalid', 'Synthetic test password', 'client') === null, 'Administrator was accepted as a client.');
    $email = 'auth-client-'.$suffix.'@example.invalid';
    $user = $auth->register('Test client', $email, 'client', 'Synthetic test password', 'Synthetic test password');
    expect(! array_key_exists('password', $user), 'Registration exposed a password hash.');
    expect($auth->authenticate($email, 'Synthetic test password', 'client')['id'] == $user['id'], 'Client could not sign in.');
    expect($auth->authenticate($email, 'Incorrect test password', 'client') === null, 'Incorrect password was accepted.');
    expect($auth->authenticate($email, 'Synthetic test password', 'lawyer') === null, 'Incorrect account type was accepted.');
    expect($auth->authenticate('absent-'.$suffix.'@example.invalid', 'Synthetic test password', 'client') === null, 'Unknown account was accepted.');

    $notification = $db->prepare('SELECT recipient_id FROM admin_notifications WHERE subject_type = ? AND subject_id = ? AND recipient_id IN (?, ?, ?, ?)');
    $notification->execute(['App\\Models\\User', $user['id'], ...$admins]);
    $recipients = array_map('intval', $notification->fetchAll(PDO::FETCH_COLUMN));
    expect($recipients === [$admins[0]], 'Client registration notification permissions are incorrect.');

    $lawyer = $auth->register('Test lawyer', 'auth-lawyer-'.$suffix.'@example.invalid', 'lawyer', 'Synthetic test password', 'Synthetic test password');
    $notification->execute(['App\\Models\\User', $lawyer['id'], ...$admins]);
    $recipients = array_map('intval', $notification->fetchAll(PDO::FETCH_COLUMN));
    sort($recipients);
    $expected = [$admins[0], $admins[1], $admins[2]];
    sort($expected);
    expect($recipients === $expected, 'Lawyer registration notification permissions are incorrect.');

    $sessions = new SessionAuthentication($auth);
    $_SESSION['csrf'] = 'synthetic-old-token';
    $oldSession = session_id();
    expect($sessions->login('auth-lawyer-'.$suffix.'@example.invalid', 'Incorrect test password', 'lawyer') === null, 'Session accepted incorrect credentials.');
    expect($sessions->currentUser() === null, 'Incorrect credentials created an authenticated session.');
    expect($sessions->login('auth-lawyer-'.$suffix.'@example.invalid', 'Synthetic test password', 'lawyer') !== null, 'Session sign-in failed.');
    expect(session_id() !== $oldSession && $_SESSION['csrf'] !== 'synthetic-old-token', 'Sign-in did not rotate session and CSRF tokens.');
    expect((int) $sessions->currentUser()['id'] === (int) $lawyer['id'], 'Authenticated session returned the wrong user.');
    $db->prepare('UPDATE users SET auth_version = auth_version + 1 WHERE id = ?')->execute([$lawyer['id']]);
    expect($sessions->currentUser() === null, 'A session remained authenticated after its auth version changed.');
    expect($sessions->login('auth-lawyer-'.$suffix.'@example.invalid', 'Synthetic test password', 'lawyer') !== null, 'Session could not authenticate again after revocation.');
    $suspend = $db->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
    $suspend->execute([$lawyer['id']]);
    expect($sessions->currentUser() === null, 'Suspended account retained an authenticated session.');
    $oldSession = session_id();
    $oldToken = $_SESSION['csrf'];
    $sessions->logout();
    expect(session_id() !== $oldSession && $_SESSION['csrf'] !== $oldToken && $sessions->currentUser() === null, 'Logout did not invalidate session and CSRF tokens.');

    try {
        $auth->register('Duplicate client', $email, 'client', 'Synthetic test password', 'Synthetic test password');
        throw new RuntimeException('Duplicate email was accepted.');
    } catch (PDOException $exception) {
        expect(($exception->errorInfo[1] ?? null) === 1062, 'Unexpected database error on duplicate email.');
    }
    expect($auth->activeUser((int) $user['id']) !== null, 'Duplicate registration damaged the surrounding transaction.');

    $update = $db->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
    $update->execute([$user['id']]);
    expect($auth->authenticate($email, 'Synthetic test password', 'client') === null, 'Inactive account was accepted.');
    expect($auth->activeUser((int) $user['id']) === null, 'Inactive account remained active in the session.');
    $update = $db->prepare('UPDATE users SET is_active = 1, deleted_at = NOW() WHERE id = ?');
    $update->execute([$user['id']]);
    expect($auth->authenticate($email, 'Synthetic test password', 'client') === null, 'Deleted account was accepted.');
    expect($auth->activeUser((int) $user['id']) === null, 'Deleted account remained active in the session.');

    $super = ['role' => 'super_admin', 'is_active' => 1, 'admin_permissions' => null];
    $moderator = ['role' => 'moderator', 'is_active' => 1, 'admin_permissions' => null];
    $administrator = ['role' => 'admin', 'is_active' => 1, 'admin_permissions' => '["lawyers"]'];
    expect(Authentication::hasAdminPermission($super, 'reports'), 'Super administrator permission failed.');
    expect(Authentication::hasAdminPermission($moderator, 'verifications'), 'Moderator verification permission failed.');
    expect(! Authentication::hasAdminPermission($moderator, 'reports'), 'Moderator received an unauthorized permission.');
    expect(Authentication::hasAdminPermission($administrator, 'lawyers'), 'Assigned administrator permission failed.');
    expect(! Authentication::hasAdminPermission($administrator, 'clients'), 'Unassigned administrator permission was granted.');
    $super['is_active'] = 0;
    expect(! Authentication::hasAdminPermission($super, 'reports'), 'Inactive administrator received permissions.');

    $longPassword = str_repeat('a', 72).'first suffix';
    $longEmail = 'auth-long-'.$suffix.'@example.invalid';
    $auth->register('Long password test', $longEmail, 'client', $longPassword, $longPassword);
    expect($auth->authenticate($longEmail, $longPassword, 'client') !== null, 'Long password sign-in failed.');
    expect($auth->authenticate($longEmail, str_repeat('a', 72).'other suffix', 'client') === null, 'Long password was truncated.');

} finally {
    $db->rollBack();
    $_SESSION = [];
    session_destroy();
}
echo "Authentication and permission checks passed.\n";
