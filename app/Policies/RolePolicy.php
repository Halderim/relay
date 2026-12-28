<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;
use App\Models\Role;

/**
 * Role management in the Admin Panel: the manage Roles Permission, and for a
 * single Role a rank above it, so nobody can change a Role at or above their own.
 */
class RolePolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function viewAny(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles);
    }

    public function create(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles);
    }

    /**
     * Renaming a Role or changing its Permissions. Everyone ranks below every Role,
     * so anyone with a Role and the Permission may change its Permissions.
     */
    public function update(Member $member, Role $role): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles)
            && $this->authorisation->ranksAbove($member, $role);
    }

    public function delete(Member $member, Role $role): bool
    {
        return ! $role->isEveryone() && $this->update($member, $role);
    }

    /**
     * Opening reorder mode. Which moves are allowed is checked per move.
     */
    public function reorder(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles);
    }
}
