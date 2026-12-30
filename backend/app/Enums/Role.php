<?php

namespace App\Enums;

/** Role of a user in their organization, stored in organization_user.role. */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Admin => Permission::cases(),
            self::Member => [
                ...self::Viewer->permissions(),
                Permission::CrmManage,
                Permission::FinanceManage,
                Permission::InventoryManage,
                Permission::InfrastructureManage,
                Permission::AnalyticsManage,
                Permission::AiUse,
            ],
            self::Viewer => [
                Permission::CrmView,
                Permission::FinanceView,
                Permission::InventoryView,
                Permission::InfrastructureView,
                Permission::AnalyticsView,
                Permission::AiView,
                Permission::MembersView,
            ],
        };
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Whether this role may assign $role, or change a user who has it.
     * Only owners decide who else is an owner or an admin.
     */
    public function governs(self $role): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Admin => in_array($role, [self::Member, self::Viewer], true),
            default => false,
        };
    }
}
