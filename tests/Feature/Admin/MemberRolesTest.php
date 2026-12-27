<?php

use App\Access\Permission;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Models\Member;
use App\Models\Role;
use Livewire\Livewire;

test('the Owner sees every Member with their Roles', function () {
    $role = Role::factory()->create(['name' => 'Moderator']);
    $member = memberWith($role);

    $this->actingAs(owner());
    $this->get('/admin/members')->assertOk()->assertSee('Moderator');

    Livewire::test(ListMembers::class)->assertCanSeeTableRecords([owner(), $member]);
});

test('the Owner can assign Roles to a Member and remove them', function () {
    $moderator = Role::factory()->create(['name' => 'Moderator']);
    $helper = Role::factory()->create(['name' => 'Helper']);
    $member = memberWith($helper);

    $this->actingAs(owner());

    Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
        ->assertFormSet(['roles' => [(string) $helper->id]])
        ->fillForm(['roles' => [(string) $moderator->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($member->fresh()->roles->pluck('name')->all())->toBe(['Moderator']);
});

test('Everyone is not offered, so it cannot be assigned or removed', function () {
    $this->actingAs(owner());

    Livewire::test(EditMember::class, ['record' => Member::factory()->create()->getRouteKey()])
        ->fillForm(['roles' => [(string) Role::everyone()->id]])
        ->call('save')
        ->assertHasFormErrors(['roles']);
});

test('assigning a Role grants its Permissions on the next request', function () {
    $admins = Role::factory()->granting(Permission::AccessAdminPanel)->create();
    $member = Member::factory()->create();

    $this->actingAs($member)->get('/admin')->assertForbidden();

    $this->actingAs(owner());
    Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
        ->fillForm(['roles' => [(string) $admins->id]])
        ->call('save');

    $this->actingAs($member->fresh())->get('/admin')->assertOk();
});

describe('as an Administrator with a Role', function () {
    beforeEach(function () {
        $this->above = Role::factory()->create(['name' => 'Senior', 'rank' => 10]);
        $this->own = Role::factory()->administrator()->create(['name' => 'Admin', 'rank' => 5]);
        $this->below = Role::factory()->create(['name' => 'Helper', 'rank' => 1]);
        $this->admin = memberWith($this->own);

        $this->actingAs($this->admin);
    });

    test('may assign and remove a Role below their own on a Member who ranks below them', function () {
        $member = Member::factory()->create();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->fillForm(['roles' => [(string) $this->below->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($member->fresh()->roles->pluck('id')->all())->toBe([$this->below->id]);

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->fillForm(['roles' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($member->fresh()->roles)->toBeEmpty();
    });

    test('may not assign a Role at or above their own highest Role', function (string $role) {
        $member = Member::factory()->create();

        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])
            ->fillForm(['roles' => [(string) $this->{$role}->id]])
            ->call('save')
            ->assertHasFormErrors(['roles']);

        expect($member->fresh()->roles)->toBeEmpty();
    })->with(['own', 'above']);

    test('may not change the Roles of a Member who ranks at or above them', function (string $who) {
        $target = match ($who) {
            'an equal' => memberWith($this->own),
            'a superior' => memberWith($this->above),
            'the Owner' => owner(),
            'themselves' => $this->admin,
        };

        Livewire::test(EditMember::class, ['record' => $target->getRouteKey()])->assertForbidden();
    })->with(['an equal', 'a superior', 'the Owner', 'themselves']);

    test('the Owner ranks above every Role, so even the highest Role cannot change the Owner\'s Roles', function () {
        $this->above->update(['permissions' => [Permission::AccessAdminPanel->value, Permission::ManageRoles->value]]);
        $this->actingAs(memberWith($this->above));

        Livewire::test(EditMember::class, ['record' => owner()->getRouteKey()])->assertForbidden();
    });
});

test('Members without the manage Roles Permission cannot change Roles', function () {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()));

    Livewire::test(ListMembers::class)->assertForbidden();
    Livewire::test(EditMember::class, ['record' => Member::factory()->create()->getRouteKey()])->assertForbidden();
});
