<?php

namespace App\Access;

use App\Models\Member;
use App\Models\Role;

/**
 * Every change to Roles that can alter who sees which Channels goes through here,
 * so Members who lose view are told at once (AccessChanges). The Admin Panel only
 * calls these; a new write path belongs here too.
 */
class Roles
{
    public function __construct(private readonly AccessChanges $access) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Role $role, array $attributes): Role
    {
        return $this->access->runAndNotify(function () use ($role, $attributes): Role {
            $role->update($attributes);

            return $role;
        });
    }

    public function delete(Role $role): bool
    {
        return $this->access->runAndNotify(fn (): bool => (bool) $role->delete());
    }

    /**
     * Give the Member exactly these Roles.
     *
     * @param  list<int>  $roleIds
     */
    public function assign(Member $member, array $roleIds): void
    {
        $this->access->runAndNotify(fn () => $member->roles()->sync($roleIds), memberIds: [$member->id]);
    }

    /**
     * @param  list<string>  $permissions
     */
    public function setEveryonePermissions(array $permissions): void
    {
        $this->access->runAndNotify(function () use ($permissions): void {
            $everyone = Role::everyone();
            $everyone->permissions = $permissions;
            $everyone->save();
        });
    }
}
