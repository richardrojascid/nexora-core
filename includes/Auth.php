<?php
declare(strict_types=1);

require_once __DIR__ . '/Permissions.php';
require_once __DIR__ . '/UserRepository.php';

class Auth
{
    private const SESSION_TIMEOUT = 28800; // 8 horas
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 900; // 15 min

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
        self::enforceTimeout();
        self::enforceActiveUser();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    public static function validateCsrf(?string $token): bool
    {
        self::startSession();
        $session = (string) ($_SESSION['_csrf'] ?? '');
        return $session !== '' && is_string($token) && hash_equals($session, $token);
    }

    public static function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return is_string($ip) ? $ip : '0.0.0.0';
    }

    public static function isLockedOut(PDO $db): bool
    {
        UserRepository::ensureSchema($db);
        $st = $db->prepare('SELECT locked_until FROM login_attempts WHERE ip = ? LIMIT 1');
        $st->execute([self::clientIp()]);
        $until = $st->fetchColumn();
        if (!$until) {
            return false;
        }
        return strtotime((string) $until) > time();
    }

    public static function registerFailedLogin(PDO $db): void
    {
        UserRepository::ensureSchema($db);
        $ip = self::clientIp();
        $now = date('c');
        $st = $db->prepare('SELECT attempts FROM login_attempts WHERE ip = ?');
        $st->execute([$ip]);
        $row = $st->fetch();
        $attempts = $row ? ((int) $row['attempts'] + 1) : 1;
        $locked = $attempts >= self::MAX_ATTEMPTS
            ? date('c', time() + self::LOCKOUT_SECONDS)
            : null;
        $db->prepare(
            'INSERT INTO login_attempts (ip, attempts, locked_until, updated_at)
             VALUES (?, ?, ?, ?)
             ON CONFLICT(ip) DO UPDATE SET
               attempts = excluded.attempts,
               locked_until = excluded.locked_until,
               updated_at = excluded.updated_at'
        )->execute([$ip, $attempts, $locked, $now]);
    }

    public static function clearLoginAttempts(PDO $db): void
    {
        $db->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([self::clientIp()]);
    }

    public static function loginWithPassword(string $username, string $password, PDO $db): bool
    {
        UserRepository::bootstrapIfEmpty($db);
        $users = new UserRepository($db);
        $user = $users->verifyLogin($username, $password);
        if ($user === null) {
            return false;
        }

        self::startSession();
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = (string) $user['username'];
        $_SESSION['user_name'] = (string) ($user['display_name'] ?: $user['name'] ?: $user['username']);
        $_SESSION['user_role'] = (string) $user['role'];
        $_SESSION['is_admin'] = ($_SESSION['user_role'] === Permissions::ROLE_ADMIN);
        $_SESSION['must_change_password'] = ((int) ($user['must_change_password'] ?? 0) === 1);
        $_SESSION['login_at'] = time();
        $_SESSION['last_activity'] = time();
        self::csrfToken();
        return true;
    }

    public static function mustChangePassword(): bool
    {
        self::startSession();
        return !empty($_SESSION['must_change_password']);
    }

    public static function clearMustChangePasswordFlag(): void
    {
        self::startSession();
        $_SESSION['must_change_password'] = false;
    }

    /** @deprecated PIN login eliminado — mantener firma para no romper includes antiguos. */
    public static function login(string $pinOrPassword, $settings = null): bool
    {
        return false;
    }

    public static function loginWithPin(string $pin, PDO $db): bool
    {
        return false;
    }

    public static function role(): string
    {
        self::startSession();
        return (string) ($_SESSION['user_role'] ?? '');
    }

    public static function userId(): int
    {
        self::startSession();
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public static function userName(): string
    {
        self::startSession();
        return (string) ($_SESSION['user_name'] ?? '');
    }

    public static function loginUsername(): string
    {
        self::startSession();
        return (string) ($_SESSION['username'] ?? '');
    }

    public static function can(string $permission): bool
    {
        return Permissions::can(self::role(), $permission);
    }

    public static function requirePermission(string $permission): void
    {
        self::requireAuth();
        if (!self::can($permission)) {
            if (self::isApiRequest()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'No tienes permiso para esta acción.']);
                exit;
            }
            http_response_code(403);
            echo 'Acceso denegado.';
            exit;
        }
    }

    public static function isAdmin(): bool
    {
        return self::role() === Permissions::ROLE_ADMIN;
    }

    public static function isSupervisora(): bool
    {
        return self::role() === Permissions::ROLE_SUPERVISORA;
    }

    public static function canAccessAdminPanel(): bool
    {
        return self::can('admin.panel');
    }

    public static function requireAdmin(): void
    {
        self::requirePermission('admin.panel');
    }

    public static function requireRoleAdmin(): void
    {
        self::requireAuth();
        if (!self::isAdmin()) {
            if (self::isApiRequest()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Solo el administrador puede realizar esta acción.']);
                exit;
            }
            http_response_code(403);
            echo 'Solo administrador.';
            exit;
        }
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    public static function check(): bool
    {
        self::startSession();
        return !empty($_SESSION['authenticated']) && self::role() !== '' && self::userId() > 0;
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            if (self::isApiRequest()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'No autorizado. Inicia sesión.']);
                exit;
            }
            header('Location: login.php');
            exit;
        }
    }

    private static function enforceTimeout(): void
    {
        if (empty($_SESSION['authenticated'])) {
            return;
        }
        $last = (int) ($_SESSION['last_activity'] ?? $_SESSION['login_at'] ?? 0);
        if ($last > 0 && (time() - $last) > self::SESSION_TIMEOUT) {
            $_SESSION = [];
            return;
        }
        $_SESSION['last_activity'] = time();
    }

    private static function enforceActiveUser(): void
    {
        if (empty($_SESSION['authenticated']) || empty($_SESSION['user_id'])) {
            return;
        }
        if (!class_exists('Database', false)) {
            return;
        }
        try {
            $db = Database::getConnection();
            $st = $db->prepare('SELECT active, role, display_name, username FROM users WHERE id = ? LIMIT 1');
            $st->execute([(int) $_SESSION['user_id']]);
            $row = $st->fetch();
            if (!$row || !(int) $row['active']) {
                $_SESSION = [];
                return;
            }
            $_SESSION['user_role'] = (string) $row['role'];
            $_SESSION['user_name'] = (string) ($row['display_name'] ?: $row['username']);
            $_SESSION['username'] = (string) $row['username'];
            $_SESSION['is_admin'] = ($_SESSION['user_role'] === Permissions::ROLE_ADMIN);
        } catch (Throwable) {
            // DB aún no lista
        }
    }

    private static function isApiRequest(): bool
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        return str_contains($uri, '/api/');
    }
}
