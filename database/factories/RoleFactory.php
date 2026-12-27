<?php

namespace Database\Factories;

use App\Access\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * New Roles rank above every existing Role unless a test sets the rank.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->jobTitle(),
            'rank' => (int) Role::query()->max('rank') + 1,
            'permissions' => [],
        ];
    }

    public function granting(Permission ...$permissions): static
    {
        return $this->state(fn (array $attributes) => [
            'permissions' => array_map(fn (Permission $permission) => $permission->value, $permissions),
        ]);
    }

    /**
     * Administrators: they may open the Admin Panel and manage Roles.
     */
    public function administrator(): static
    {
        return $this->granting(Permission::AccessAdminPanel, Permission::ManageRoles);
    }
}
