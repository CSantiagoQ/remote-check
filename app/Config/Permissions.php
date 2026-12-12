<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Permissions extends BaseConfig
{
    /**
     * Permisos asignados por rol.
     * ADMIN hereda explícitamente las capacidades administrativas y operativas.
     * USER queda limitado a su área personal.
     *
     * @var array<string, list<string>>
     */
    public array $rolePermissions = [
        'USER' => [
            'dashboard.user',
            'verification.remote',
            'user.name.view',
            'history.own.view',
            'profile.photo.own.view',
            'receipt.own.view',
        ],
        'OPERADOR' => [
            'dashboard.operator',
            'staff.list',
            'staff.photo.manage',
            'user.name.view',
            'verification.local',
            'verification.status',
            'history.staff.view',
            'profile.photo.staff.view',
            'receipt.staff.view',
        ],
        'ADMIN' => [
            'dashboard.operator',
            'staff.list',
            'staff.photo.manage',
            'user.name.view',
            'verification.local',
            'verification.status',
            'history.staff.view',
            'profile.photo.staff.view',
            'receipt.staff.view',
            'admin.approvals.manage',
            'admin.periods.manage',
            'admin.attendance_limits.manage',
            'admin.remote_links.create',
            'rekognition.maintenance',
        ],
    ];

    public function roleHasPermission(?string $role, string $permission): bool
    {
        if (!$role || !isset($this->rolePermissions[$role])) {
            return false;
        }

        return in_array($permission, $this->rolePermissions[$role], true);
    }

    /**
     * @param list<string> $permissions
     */
    public function roleHasAnyPermission(?string $role, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->roleHasPermission($role, $permission)) {
                return true;
            }
        }

        return false;
    }
}
