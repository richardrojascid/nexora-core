<?php
declare(strict_types=1);

/**
 * Matriz de permisos — Nexora POS.
 * Roles: admin | supervisora | mesera (≡ cajera)
 */
final class Permissions
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPERVISORA = 'supervisora';
    public const ROLE_MESERA = 'mesera';

    /** @var array<string, list<string>> */
    private const MAP = [
        // Admin técnico: todo excepto export Excel (solo Supervisora).
        self::ROLE_ADMIN => [
            'pos.sell',
            'pos.charge',
            'pos.print',
            'pos.reprint',
            'pos.printer',
            'pos.orders',
            'menu.manage',
            'inventory.manage',
            'theme.manage',
            'analytics.view',
            'reports.view',
            'users.manage_all',
            'users.manage_meseras',
            'admin.panel',
            'admin.system',
        ],
        self::ROLE_SUPERVISORA => [
            'pos.sell',
            'pos.charge',
            'pos.print',
            'pos.reprint',
            'pos.printer',
            'pos.orders',
            'menu.manage',
            'inventory.manage',
            'theme.manage',
            'analytics.view',
            'reports.view',
            'reports.export_excel',
            'users.manage_meseras',
            'admin.panel',
        ],
        self::ROLE_MESERA => [
            'pos.sell',
            'pos.charge',
            'pos.print',
            'pos.reprint',
            'pos.printer',
            'pos.orders',
        ],
    ];

    public static function roles(): array
    {
        return [self::ROLE_ADMIN, self::ROLE_SUPERVISORA, self::ROLE_MESERA];
    }

    public static function isValidRole(string $role): bool
    {
        return in_array($role, self::roles(), true);
    }

    public static function can(string $role, string $permission): bool
    {
        if (!self::isValidRole($role)) {
            return false;
        }
        return in_array($permission, self::MAP[$role] ?? [], true);
    }

    public static function canManageRole(string $actorRole, string $targetRole): bool
    {
        $targetRole = self::normalizeStaffRole($targetRole);
        if ($actorRole === self::ROLE_ADMIN) {
            // Admin técnico puede administrar cualquier perfil, incluido otro admin.
            return self::isValidRole($targetRole) || $targetRole === self::ROLE_ADMIN;
        }
        if ($actorRole === self::ROLE_SUPERVISORA) {
            // Solo equipo operativo. Nunca admin ni otra supervisora.
            return $targetRole === self::ROLE_MESERA;
        }
        return false;
    }

    /** mesera ≡ cajera (mismo perfil operativo). */
    public static function normalizeStaffRole(string $role): string
    {
        $role = strtolower(trim($role));
        if ($role === 'cajera' || $role === 'mesera/cajera' || $role === 'cashier') {
            return self::ROLE_MESERA;
        }
        return $role;
    }

    public static function isHiddenFromSupervisora(string $role): bool
    {
        return self::normalizeStaffRole($role) === self::ROLE_ADMIN;
    }
}
