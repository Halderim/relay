<?php

use App\Access\Permission;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Member;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Concerns\FreshInstance;

/**
 * Role names from highest to lowest rank, Everyone left out.
 *
 * @return list<string>
 */
function rolesByRank(): array
{
    return Role::query()->assignable()->orderByDesc('rank')->pluck('name')->all();
}

describe('as the Owner', function () {
    beforeEach(function () {
        $this->actingAs(owner());
    });

    test('lists the Roles from the highest rank down, without Everyone', function () {
        $low = Role::factory()->create(['name' => 'Helper']);
        $high = Role::factory()->create(['name' => 'Moderator']);

        $this->get('/admin/roles')->assertOk();

        Livewire::test(ListRoles::class)
            ->assertCanSeeTableRecords([$high, $low], inOrder: true)
            ->assertCanNotSeeTableRecords([Role::everyone()]);
    });

    test('creates a Role with a name and Permissions at the bottom, just above Everyone', function () {
        Role::factory()->create(['name' => 'Moderator']);

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Helper',
                'permissions' => [Permission::DeleteOthersMessages->value, Permission::TimeoutMembers->value],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $helper = Role::query()->where('name', 'Helper')->sole();

        expect($helper->permissions)->toBe([Permission::DeleteOthersMessages->value, Permission::TimeoutMembers->value])
            ->and(rolesByRank())->toBe(['Moderator', 'Helper'])
            ->and($helper->rank)->toBeGreaterThan(Role::everyone()->rank);
    });

    test('a Role needs a name', function (string $name) {
        Livewire::test(CreateRole::class)
            ->fillForm(['name' => $name])
            ->call('create')
            ->assertHasFormErrors(['name']);

        expect(rolesByRank())->toBe([]);
    })->with(['empty' => '', 'too long' => str_repeat('a', 101)]);

    test('renames a Role and changes its Permissions', function () {
        $role = Role::factory()->granting(Permission::BanMembers)->create(['name' => 'Mods']);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet(['name' => 'Mods', 'permissions' => [Permission::BanMembers->value]])
            ->fillForm(['name' => 'Moderators', 'permissions' => [Permission::TimeoutMembers->value]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($role->fresh())
            ->name->toBe('Moderators')
            ->permissions->toBe([Permission::TimeoutMembers->value]);
    });

    test('deletes a Role, and its Members lose it', function () {
        $role = Role::factory()->create();
        $member = memberWith($role);

        Livewire::test(ListRoles::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($role));

        expect(Role::query()->find($role->id))->toBeNull()
            ->and($member->fresh()->roles)->toBeEmpty();
    });

    test('reorders the Roles by rank', function () {
        $admin = Role::factory()->create(['name' => 'Admin']);
        $moderator = Role::factory()->create(['name' => 'Moderator']);
        $helper = Role::factory()->create(['name' => 'Helper']);

        // The new order, highest rank first.
        Livewire::test(ListRoles::class)
            ->call('reorderTable', [$helper->id, $admin->id, $moderator->id]);

        expect(rolesByRank())->toBe(['Helper', 'Admin', 'Moderator'])
            ->and(Role::everyone()->rank)->toBe(0);
    });

    test('edits the Permissions of Everyone', function () {
        Livewire::test(ListRoles::class)
            ->callAction('everyone', data: ['permissions' => [Permission::ViewChannel->value, Permission::CreateInvites->value]])
            ->assertHasNoFormErrors();

        expect(Role::everyone()->permissions)->toBe([Permission::ViewChannel->value, Permission::CreateInvites->value]);
    });

    test('cannot delete Everyone', function () {
        $everyone = Role::everyone();

        expect(owner()->can('delete', $everyone))->toBeFalse();

        $this->get("/admin/roles/{$everyone->id}/edit")->assertNotFound();
    });
});

test('Everyone exists as soon as Setup is complete', function () {
    expect(Role::everyone())
        ->name->toBe('Everyone')
        ->rank->toBe(0)
        ->permissions->toContain(Permission::ViewChannel->value, Permission::PostMessages->value);
})->uses(FreshInstance::class);

describe('as an Administrator with a Role', function () {
    beforeEach(function () {
        $this->above = Role::factory()->create(['name' => 'Senior', 'rank' => 10]);
        $this->own = Role::factory()
            ->granting(Permission::AccessAdminPanel, Permission::ManageRoles, Permission::TimeoutMembers)
            ->create(['name' => 'Admin', 'rank' => 5]);
        $this->below = Role::factory()->create(['name' => 'Helper', 'rank' => 1]);

        $this->actingAs(memberWith($this->own));
    });

    test('may edit a Role below their own', function () {
        Livewire::test(EditRole::class, ['record' => $this->below->getRouteKey()])
            ->fillForm(['name' => 'Helpers', 'permissions' => [Permission::TimeoutMembers->value]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->below->fresh()->name)->toBe('Helpers');
    });

    test('may not edit or delete their own Role or one above it', function (string $role) {
        Livewire::test(EditRole::class, ['record' => $this->{$role}->getRouteKey()])->assertForbidden();

        Livewire::test(ListRoles::class)
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->{$role}));
    })->with(['own', 'above']);

    test('may not grant a Permission they do not hold', function () {
        Livewire::test(EditRole::class, ['record' => $this->below->getRouteKey()])
            ->fillForm(['permissions' => [Permission::BanMembers->value]])
            ->call('save')
            ->assertHasFormErrors(['permissions']);

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Banners', 'permissions' => [Permission::BanMembers->value]])
            ->call('create')
            ->assertHasFormErrors(['permissions']);

        expect($this->below->fresh()->permissions)->toBe([]);
    });

    test('may not take away a Permission they do not hold, but keeps it when saving other changes', function () {
        $this->below->update(['permissions' => [Permission::BanMembers->value]]);

        Livewire::test(EditRole::class, ['record' => $this->below->getRouteKey()])
            ->fillForm(['permissions' => []])
            ->call('save')
            ->assertHasFormErrors(['permissions']);

        Livewire::test(EditRole::class, ['record' => $this->below->getRouteKey()])
            ->fillForm(['name' => 'Renamed', 'permissions' => [Permission::BanMembers->value, Permission::TimeoutMembers->value]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->below->fresh()->permissions)->toBe([Permission::BanMembers->value, Permission::TimeoutMembers->value]);
    });

    test('may reorder the Roles below their own', function () {
        $other = Role::factory()->create(['name' => 'Trial', 'rank' => 2]);

        // Senior, Admin, then Helper above Trial.
        Livewire::test(ListRoles::class)
            ->call('reorderTable', [$this->above->id, $this->own->id, $this->below->id, $other->id])
            ->assertNotNotified();

        expect(rolesByRank())->toBe(['Senior', 'Admin', 'Helper', 'Trial']);
    });

    test('may not move a Role up to or above their own, nor move their own or a higher one', function (Closure $order) {
        $before = rolesByRank();

        Livewire::test(ListRoles::class)
            ->call('reorderTable', $order($this->above->id, $this->own->id, $this->below->id))
            ->assertNotified(__('access.cannot_reorder'));

        expect(rolesByRank())->toBe($before);
    })->with([
        'a lower Role above their own' => [fn ($above, $own, $below) => [$above, $below, $own]],
        'their own Role to the top' => [fn ($above, $own, $below) => [$own, $above, $below]],
    ]);
});

test('Members without the manage Roles Permission cannot manage Roles', function () {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()));

    Livewire::test(ListRoles::class)->assertForbidden();
    Livewire::test(CreateRole::class)->assertForbidden();
});

test('a Member with only Everyone cannot change Everyone, even with the manage Roles Permission', function () {
    $everyone = Role::everyone();
    $everyone->update(['permissions' => [Permission::AccessAdminPanel->value, Permission::ManageRoles->value]]);

    $this->actingAs(Member::factory()->create());

    Livewire::test(ListRoles::class)->assertActionHidden('everyone');
});
