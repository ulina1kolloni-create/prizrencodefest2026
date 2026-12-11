<?php

declare(strict_types=1);

final class Authentication
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function authenticate(string $email, string $password, ?string $requestedRole): ?array
    {
        if ($requestedRole !== null && ! in_array($requestedRole, ['client', 'lawyer', 'administrator'], true)) {
            throw new InvalidArgumentException('Invalid account type.');
        }

        $statement = $this->db->prepare('SELECT id, name, email, role, is_active, admin_permissions, auth_version, password FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1');
        $statement->execute([$email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        $hash = $user === false ? password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT, ['cost' => 12]) : $user['password'];
        $validPassword = password_verify($password, $hash);

        if ($user === false || ! $validPassword || ! (bool) $user['is_active']) {
            return null;
        }

        $roleMatches = $requestedRole === null
            || ($requestedRole === 'administrator'
                ? in_array($user['role'], ['super_admin', 'admin', 'moderator'], true)
                : $requestedRole === $user['role']);
        if (! $roleMatches) {
            return null;
        }

        unset($user['password']);

        return $user;
    }

    public function activeUser(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT id, name, email, role, is_active, admin_permissions, auth_version FROM users WHERE id = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $statement->execute([$id]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        return $user === false ? null : $user;
    }

    public function setRememberToken(int $id, ?string $hash): void
    {
        $statement = $this->db->prepare('UPDATE users SET remember_token = ? WHERE id = ?');
        $statement->execute([$hash, $id]);
    }

    public function rememberedUser(int $id, string $hash): ?array
    {
        $statement = $this->db->prepare('SELECT id, name, email, role, is_active, admin_permissions, auth_version FROM users WHERE id = ? AND remember_token = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $statement->execute([$id, $hash]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        return $user === false ? null : $user;
    }

    public function notifyAdministrators(array $permissions, string $title, string $body, ?int $subjectId = null): void
    {
        $administrators = $this->db->query("SELECT id, role, is_active, admin_permissions FROM users WHERE role IN ('super_admin', 'admin', 'moderator') AND is_active = 1 AND deleted_at IS NULL");
        $notification = $this->db->prepare('INSERT INTO admin_notifications (recipient_id, type, title, body, subject_type, subject_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
        foreach ($administrators as $administrator) {
            foreach ($permissions as $permission) {
                if (self::hasAdminPermission($administrator, $permission)) {
                    $notification->execute([$administrator['id'], $permissions[0] ?? 'platform', $title, $body, $subjectId === null ? null : 'App\\Models\\User', $subjectId]);
                    break;
                }
            }
        }
    }

    public static function hasAdminPermission(array $user, string $permission): bool
    {
        if (! (bool) $user['is_active']) {
            return false;
        }
        if ($user['role'] === 'super_admin') {
            return true;
        }
        if ($user['role'] === 'moderator') {
            return in_array($permission, ['dashboard', 'verifications'], true);
        }
        if ($user['role'] !== 'admin') {
            return false;
        }
        $permissions = $user['admin_permissions'] === null
            ? []
            : json_decode($user['admin_permissions'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($permissions)) {
            throw new UnexpectedValueException('Invalid administrator permissions.');
        }

        return in_array($permission, $permissions, true);
    }

    public function register(string $name, string $email, string $role, string $password, string $confirmation): array
    {
        $name = trim($name);
        $email = trim($email);
        if ($name === '' || ! mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Invalid name.');
        }
        if (strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email.');
        }
        if (! in_array($role, ['client', 'lawyer'], true)) {
            throw new InvalidArgumentException('Invalid account type.');
        }
        if (! mb_check_encoding($password, 'UTF-8') || str_contains($password, "\0") || mb_strlen($password, 'UTF-8') < 8 || $password !== $confirmation) {
            throw new InvalidArgumentException('Invalid password or confirmation.');
        }

        if (strlen($password) > 72 && ! defined('PASSWORD_ARGON2ID')) {
            throw new RuntimeException('Long passwords require Argon2id support.');
        }
        $algorithm = strlen($password) > 72 ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = $algorithm === PASSWORD_BCRYPT
            ? password_hash($password, $algorithm, ['cost' => 12])
            : password_hash($password, $algorithm);

        $nested = $this->db->inTransaction();
        $savepoint = 'counsel_registration_'.bin2hex(random_bytes(6));
        if ($nested) {
            $this->db->exec('SAVEPOINT '.$savepoint);
        } else {
            $this->db->beginTransaction();
        }

        try {
            $insert = $this->db->prepare('INSERT INTO users (name, email, role, password, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
            $insert->execute([$name, $email, $role, $hash]);
            $id = (int) $this->db->lastInsertId();
            $permissions = $role === 'lawyer' ? ['verifications', 'lawyers'] : ['clients'];
            $title = $role === 'lawyer' ? 'New lawyer registration' : 'New client registration';
            $this->notifyAdministrators($permissions, $title, $name.' created a '.$role.' account.', $id);

            if ($nested) {
                $this->db->exec('RELEASE SAVEPOINT '.$savepoint);
            } else {
                $this->db->commit();
            }
        } catch (Throwable $exception) {
            if ($nested) {
                $this->db->exec('ROLLBACK TO SAVEPOINT '.$savepoint);
                $this->db->exec('RELEASE SAVEPOINT '.$savepoint);
            } elseif ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return ['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role, 'is_active' => 1, 'admin_permissions' => null, 'auth_version' => 1];
    }
}
