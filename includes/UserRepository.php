<?php
declare(strict_types=1);

require_once __DIR__ . '/Permissions.php';

class UserRepository
{
    public function __construct(private PDO $db)
    {
    }

    public static function ensureSchema(PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT,
                display_name TEXT,
                name TEXT,
                role TEXT NOT NULL,
                password_hash TEXT,
                pin_hash TEXT,
                active INTEGER NOT NULL DEFAULT 1,
                created_by INTEGER,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                locked_until TEXT,
                updated_at TEXT NOT NULL,
                UNIQUE(ip)
            );

            CREATE TABLE IF NOT EXISTS print_audit (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                user_id INTEGER,
                username TEXT,
                display_name TEXT,
                action TEXT NOT NULL DEFAULT 'reprint',
                created_at TEXT NOT NULL
            );
        ");

        self::migrateColumns($db);
        self::migrateLegacyUsers($db);
    }

    private static function migrateColumns(PDO $db): void
    {
        $cols = array_column($db->query('PRAGMA table_info(users)')->fetchAll(), 'name');
        $add = static function (string $sql) use ($db, $cols): void {
            // no-op helper marker
        };
        unset($add);
        if (!in_array('username', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN username TEXT');
        }
        if (!in_array('display_name', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN display_name TEXT');
        }
        if (!in_array('password_hash', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN password_hash TEXT');
        }
        if (!in_array('pin_hash', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN pin_hash TEXT');
        }
        if (!in_array('name', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN name TEXT');
        }
        if (!in_array('must_change_password', $cols, true)) {
            $db->exec('ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0');
        }

        $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username ON users(username)');
    }

    /** Migra filas PIN-only → username/password. */
    private static function migrateLegacyUsers(PDO $db): void
    {
        $rows = $db->query('SELECT * FROM users')->fetchAll();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $display = trim((string) ($row['display_name'] ?? $row['name'] ?? ''));
            $username = trim((string) ($row['username'] ?? ''));
            $passHash = (string) ($row['password_hash'] ?? '');
            $pinHash = (string) ($row['pin_hash'] ?? '');
            $role = (string) ($row['role'] ?? Permissions::ROLE_MESERA);

            if ($display === '') {
                $display = match ($role) {
                    Permissions::ROLE_ADMIN => 'Administrador',
                    Permissions::ROLE_SUPERVISORA => 'Supervisora',
                    default => 'Mesera',
                };
            }
            if ($username === '') {
                $username = match ($role) {
                    Permissions::ROLE_ADMIN => 'admin',
                    Permissions::ROLE_SUPERVISORA => 'supervisora',
                    default => 'mesera' . ($id > 1 ? (string) $id : ''),
                };
                // evitar colisión
                $base = $username;
                $n = 1;
                while (self::usernameExists($db, $username, $id)) {
                    $username = $base . $n;
                    $n++;
                }
            }

            if ($passHash === '' && $pinHash !== '') {
                // Conservar hash existente como password_hash (sigue siendo bcrypt válido).
                $passHash = $pinHash;
            }

            $db->prepare(
                'UPDATE users SET username = ?, display_name = ?, name = ?, password_hash = ?, updated_at = ? WHERE id = ?'
            )->execute([$username, $display, $display, $passHash !== '' ? $passHash : null, date('c'), $id]);
        }
    }

    private static function usernameExists(PDO $db, string $username, ?int $exceptId = null): bool
    {
        if ($exceptId) {
            $st = $db->prepare('SELECT id FROM users WHERE lower(username) = lower(?) AND id != ? LIMIT 1');
            $st->execute([$username, $exceptId]);
        } else {
            $st = $db->prepare('SELECT id FROM users WHERE lower(username) = lower(?) LIMIT 1');
            $st->execute([$username]);
        }
        return (bool) $st->fetchColumn();
    }

    public static function bootstrapIfEmpty(PDO $db): void
    {
        self::ensureSchema($db);
        $count = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($count > 0) {
            // Asegurar password_hash en filas migradas sin hash
            self::ensureTestPasswords($db);
            return;
        }

        $now = date('c');
        $ins = $db->prepare(
            'INSERT INTO users (username, display_name, name, role, password_hash, active, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, NULL, ?, ?)'
        );

        $adminUser = env_string('NEXORA_ADMIN_USER', 'admin');
        $adminPass = env_string('NEXORA_ADMIN_PASSWORD', '');
        $supUser = env_string('NEXORA_SUPERVISORA_USER', 'supervisora');
        $supPass = env_string('NEXORA_SUPERVISORA_PASSWORD', '');
        $mesUser = env_string('NEXORA_MESERA_USER', 'mesera');
        $mesPass = env_string('NEXORA_MESERA_PASSWORD', '');

        if (defined('APP_ENV') && APP_ENV !== 'production') {
            if ($adminPass === '') {
                $adminPass = 'AdminTemp!2026';
            }
            if ($supPass === '') {
                $supPass = 'SuperTemp!2026';
            }
            if ($mesPass === '') {
                $mesPass = 'MeseraTemp!2026';
            }
        }

        if ($adminPass !== '') {
            $ins->execute([$adminUser, 'Administrador Nexora', 'Administrador Nexora', Permissions::ROLE_ADMIN, password_hash($adminPass, PASSWORD_DEFAULT), $now, $now]);
        }
        if ($supPass !== '') {
            $ins->execute([$supUser, 'Supervisora', 'Supervisora', Permissions::ROLE_SUPERVISORA, password_hash($supPass, PASSWORD_DEFAULT), $now, $now]);
        }
        if ($mesPass !== '') {
            $ins->execute([$mesUser, 'Mesera', 'Mesera', Permissions::ROLE_MESERA, password_hash($mesPass, PASSWORD_DEFAULT), $now, $now]);
        }
    }

    /**
     * Solo TEST/non-prod: una vez, migra credenciales a usuario/contraseña temporales fuertes.
     * Flag en settings: auth_credentials_v2=1
     */
    private static function ensureTestPasswords(PDO $db): void
    {
        if (!defined('APP_ENV') || APP_ENV === 'production') {
            return;
        }
        try {
            $flag = $db->query("SELECT value FROM settings WHERE key = 'auth_credentials_v2' LIMIT 1")->fetchColumn();
            if ((string) $flag === '1') {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $defaultsByRole = [
            Permissions::ROLE_ADMIN => ['admin', env_string('NEXORA_ADMIN_PASSWORD', 'AdminTemp!2026'), 'Administrador Nexora'],
            Permissions::ROLE_SUPERVISORA => ['supervisora', env_string('NEXORA_SUPERVISORA_PASSWORD', 'SuperTemp!2026'), 'Supervisora'],
            Permissions::ROLE_MESERA => ['mesera', env_string('NEXORA_MESERA_PASSWORD', 'MeseraTemp!2026'), 'Mesera'],
        ];

        $seenRole = [];
        foreach ($db->query('SELECT * FROM users ORDER BY id')->fetchAll() as $row) {
            $role = (string) $row['role'];
            if (!isset($defaultsByRole[$role]) || isset($seenRole[$role])) {
                // meseras adicionales: forzar username si falta, password temporal única
                $username = trim((string) ($row['username'] ?? ''));
                if ($username === '') {
                    $username = 'mesera' . $row['id'];
                    $db->prepare('UPDATE users SET username=?, display_name=COALESCE(NULLIF(display_name,\'\'), username), password_hash=?, updated_at=? WHERE id=?')
                        ->execute([$username, password_hash('MeseraTemp!' . $row['id'] . 'x', PASSWORD_DEFAULT), date('c'), (int) $row['id']]);
                }
                continue;
            }
            $seenRole[$role] = true;
            [$u, $p, $d] = $defaultsByRole[$role];
            $db->prepare(
                'UPDATE users SET username=?, display_name=?, name=?, password_hash=?, updated_at=? WHERE id=?'
            )->execute([$u, $d, $d, password_hash($p, PASSWORD_DEFAULT), date('c'), (int) $row['id']]);
        }

        $db->prepare(
            "INSERT INTO settings (key, value) VALUES ('auth_credentials_v2', '1')
             ON CONFLICT(key) DO UPDATE SET value = excluded.value"
        )->execute();
    }

    public static function validatePasswordStrength(string $password): void
    {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres.');
        }
        if (preg_match('/^\d{4,8}$/', $password)) {
            throw new InvalidArgumentException('No se permiten PIN numéricos cortos como contraseña.');
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            throw new InvalidArgumentException('La contraseña debe incluir letras y números.');
        }
    }

    public static function validateUsername(string $username): void
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{3,32}$/', $username)) {
            throw new InvalidArgumentException('Usuario inválido (3-32: letras, números, . _ -).');
        }
    }

    public function findById(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function findByUsername(string $username): ?array
    {
        $st = $this->db->prepare('SELECT * FROM users WHERE lower(username) = lower(?) LIMIT 1');
        $st->execute([trim($username)]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function verifyLogin(string $username, string $password): ?array
    {
        $user = $this->findByUsername($username);
        if ($user === null || !(int) $user['active']) {
            return null;
        }
        $hash = (string) ($user['password_hash'] ?? '');
        if ($hash === '' || !password_verify($password, $hash)) {
            return null;
        }
        return $user;
    }

    /** @return list<array<string,mixed>> */
    public function listUsers(?string $role = null): array
    {
        if ($role !== null) {
            $st = $this->db->prepare(
                'SELECT id, username, display_name, name, role, active, created_at, updated_at
                 FROM users WHERE role = ? ORDER BY display_name, username'
            );
            $st->execute([$role]);
            return $st->fetchAll();
        }
        return $this->db->query(
            'SELECT id, username, display_name, name, role, active, created_at, updated_at FROM users ORDER BY
             CASE role WHEN \'admin\' THEN 0 WHEN \'supervisora\' THEN 1 ELSE 2 END, username'
        )->fetchAll();
    }

    /**
     * Equipo visible para Supervisora: solo mesera/cajera.
     * Nunca incluye admin (ni aunque se busque por username).
     *
     * @return list<array<string,mixed>>
     */
    public function listTeamForSupervisora(?string $query = null): array
    {
        $sql = 'SELECT id, username, display_name, name, role, active, created_at, updated_at
                FROM users
                WHERE role IN (\'mesera\', \'cajera\')';
        $params = [];
        if ($query !== null && trim($query) !== '') {
            $sql .= ' AND (username LIKE ? OR display_name LIKE ? OR name LIKE ?)';
            $like = '%' . trim($query) . '%';
            $params = [$like, $like, $like];
        }
        $sql .= ' ORDER BY active DESC, display_name COLLATE NOCASE, username COLLATE NOCASE';
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function updateProfile(int $id, string $displayName, ?string $username = null): void
    {
        $displayName = trim($displayName);
        if ($displayName === '') {
            throw new InvalidArgumentException('El nombre no puede estar vacío.');
        }
        if ($username !== null) {
            self::validateUsername($username);
            $other = $this->findByUsername($username);
            if ($other !== null && (int) $other['id'] !== $id) {
                throw new InvalidArgumentException('Ese usuario ya existe.');
            }
            $this->db->prepare(
                'UPDATE users SET display_name = ?, name = ?, username = ?, updated_at = ? WHERE id = ?'
            )->execute([$displayName, $displayName, $username, date('c'), $id]);
            return;
        }
        $this->rename($id, $displayName);
    }

    /** Ventas / reimpresiones / inventario / auditoría asociada al user_id. */
    public function hasActivity(int $userId): bool
    {
        $checks = [
            'SELECT COUNT(*) FROM print_audit WHERE user_id = ?',
            'SELECT COUNT(*) FROM inventory_movements WHERE user_id = ?',
        ];
        foreach ($checks as $sql) {
            try {
                $st = $this->db->prepare($sql);
                $st->execute([$userId]);
                if ((int) $st->fetchColumn() > 0) {
                    return true;
                }
            } catch (Throwable) {
                // tabla puede no existir aún
            }
        }
        // Pedidos: waiter_name suele coincidir con display_name o username
        $user = $this->findById($userId);
        if ($user) {
            $names = array_filter([
                trim((string) ($user['display_name'] ?? '')),
                trim((string) ($user['name'] ?? '')),
                trim((string) ($user['username'] ?? '')),
            ]);
            foreach ($names as $n) {
                $st = $this->db->prepare('SELECT COUNT(*) FROM orders WHERE waiter_name = ?');
                $st->execute([$n]);
                if ((int) $st->fetchColumn() > 0) {
                    return true;
                }
            }
        }
        return false;
    }

    public function create(
        string $username,
        string $displayName,
        string $role,
        string $password,
        ?int $createdBy,
        bool $mustChangePassword = false
    ): int {
        $role = Permissions::normalizeStaffRole($role);
        if (!Permissions::isValidRole($role)) {
            throw new InvalidArgumentException('Rol inválido.');
        }
        self::validateUsername($username);
        self::validatePasswordStrength($password);
        if ($this->findByUsername($username) !== null) {
            throw new InvalidArgumentException('Ese usuario ya existe.');
        }
        $now = date('c');
        $displayName = trim($displayName);
        if ($displayName === '') {
            $displayName = $username;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        // pin_hash legacy puede ser NOT NULL en DBs antiguas: espejamos password_hash.
        $st = $this->db->prepare(
            'INSERT INTO users (username, display_name, name, role, password_hash, pin_hash, active, must_change_password, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)'
        );
        $st->execute([
            $username,
            $displayName,
            $displayName,
            $role,
            $hash,
            $hash,
            $mustChangePassword ? 1 : 0,
            $createdBy,
            $now,
            $now,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->prepare('UPDATE users SET active = ?, updated_at = ? WHERE id = ?')
            ->execute([$active ? 1 : 0, date('c'), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }

    public function changePassword(int $id, string $newPassword): void
    {
        self::validatePasswordStrength($newPassword);
        $this->db->prepare(
            'UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?'
        )->execute([password_hash($newPassword, PASSWORD_DEFAULT), date('c'), $id]);
    }

    public function rename(int $id, string $displayName): void
    {
        $displayName = trim($displayName);
        if ($displayName === '') {
            throw new InvalidArgumentException('El nombre no puede estar vacío.');
        }
        $this->db->prepare('UPDATE users SET display_name = ?, name = ?, updated_at = ? WHERE id = ?')
            ->execute([$displayName, $displayName, date('c'), $id]);
    }
}
