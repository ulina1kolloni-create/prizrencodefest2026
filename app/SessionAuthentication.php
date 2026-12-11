<?php

declare(strict_types=1);

final class SessionAuthentication
{
    public function __construct(private readonly Authentication $authentication)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new LogicException('An active session is required.');
        }
    }

    public static function start(string $base): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new LogicException('Session has already been started.');
        }
        if (ini_set('session.use_strict_mode', '1') === false
            || ini_set('session.use_only_cookies', '1') === false
            || session_name('counsel_php_session') === false) {
            throw new RuntimeException('Unable to configure session.');
        }
        if (! session_set_cookie_params([
            'path' => $base === '' ? '/' : $base.'/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Unable to configure session cookie.');
        }
        if (! session_start()) {
            throw new RuntimeException('Unable to start session.');
        }
    }

    public function login(string $email, string $password, ?string $role, bool $remember = false): ?array
    {
        $user = $this->authentication->authenticate($email, $password, $role);
        if ($user === null) {
            return null;
        }
        $this->establish($user);
        if ($remember) {
            $expires = time() + 60 * 60 * 24 * 365;
            $token = bin2hex(random_bytes(32));
            $this->authentication->setRememberToken((int) $user['id'], hash('sha256', $expires.':'.$token));
            $this->rememberCookie($user['id'].':'.$expires.':'.$token, $expires);
        }

        return $user;
    }

    public function register(string $name, string $email, string $role, string $password, string $confirmation): array
    {
        $user = $this->authentication->register($name, $email, $role, $password, $confirmation);
        $this->establish($user);

        return $user;
    }

    public function currentUser(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (! is_int($id) || $id < 1) {
            $remembered = $this->parseRememberCookie();
            if ($remembered === null || $remembered[1] < time()) {
                return null;
            }
            [$rememberedId, $expires, $token] = $remembered;
            $user = $this->authentication->rememberedUser($rememberedId, hash('sha256', $expires.':'.$token));
            if ($user !== null) {
                $this->establish($user);
            }

            return $user;
        }
        $user = $this->authentication->activeUser($id);
        $sessionVersion = $_SESSION['auth_version'] ?? null;
        if ($user === null || ! is_int($sessionVersion) || $sessionVersion !== (int) $user['auth_version']) {
            unset($_SESSION['user_id'], $_SESSION['auth_version']);
            return null;
        }

        return $user;
    }

    public function logout(): void
    {
        $id = $_SESSION['user_id'] ?? null;
        if (is_int($id) && $id > 0) {
            $this->authentication->setRememberToken($id, null);
        }
        $this->rememberCookie('', time() - 3600);
        unset($_COOKIE['counsel_php_remember']);
        $_SESSION = [];
        if (! session_regenerate_id(true)) {
            throw new RuntimeException('Unable to regenerate session.');
        }
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    private function establish(array $user): void
    {
        if (! session_regenerate_id(true)) {
            throw new RuntimeException('Unable to regenerate session.');
        }
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_version'] = (int) ($user['auth_version'] ?? 1);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    private function parseRememberCookie(): ?array
    {
        $cookie = $_COOKIE['counsel_php_remember'] ?? null;
        if (! is_string($cookie) || ! preg_match('/\A([1-9][0-9]{0,18}):([0-9]{1,10}):([a-f0-9]{64})\z/', $cookie, $parts)) {
            return null;
        }

        return [(int) $parts[1], (int) $parts[2], $parts[3]];
    }

    private function rememberCookie(string $value, int $expires): void
    {
        $params = session_get_cookie_params();
        if (! setcookie('counsel_php_remember', $value, [
            'expires' => $expires,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Unable to set remember-me cookie.');
        }
    }
}
