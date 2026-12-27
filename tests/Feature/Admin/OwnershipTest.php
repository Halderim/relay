<?php

use App\Access\Permission;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Members\Ownership;
use App\Models\Member;
use App\Models\Role;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = owner();
    $this->owner->forceFill(['password' => 'Correct-Horse-7'])->save();
    $this->successor = Member::factory()->create(['display_name' => 'Ada']);
});

test('the Owner hands ownership to another Member with their password', function () {
    $this->actingAs($this->owner);

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('handOverOwnership')->table($this->successor), ['password' => 'Correct-Horse-7'])
        ->assertHasNoFormErrors()
        ->assertRedirect(route('dashboard'));

    expect(Member::owner()?->id)->toBe($this->successor->id)
        ->and($this->owner->fresh()->isOwner())->toBeFalse()
        ->and(Member::query()->where('is_owner', true)->count())->toBe(1);
});

test('a wrong password changes nothing', function () {
    $this->actingAs($this->owner);

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('handOverOwnership')->table($this->successor), ['password' => 'wrong'])
        ->assertHasFormErrors(['password']);

    expect(Member::owner()?->id)->toBe($this->owner->id);
});

test('only the Owner is offered it, and only for verified Members who aren\'t banned', function () {
    $unverified = Member::factory()->unverified()->create();
    $banned = Member::factory()->create(['banned_at' => now()]);
    $this->actingAs($this->owner);

    Livewire::test(ListMembers::class)
        ->assertActionVisible(TestAction::make('handOverOwnership')->table($this->successor))
        ->assertActionHidden(TestAction::make('handOverOwnership')->table($unverified))
        ->assertActionHidden(TestAction::make('handOverOwnership')->table($banned))
        ->assertActionHidden(TestAction::make('handOverOwnership')->table($this->owner));

    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel, Permission::ManageRoles)->create()));

    Livewire::test(ListMembers::class)
        ->assertActionHidden(TestAction::make('handOverOwnership')->table($this->successor));
});

test('after handing over, the former Owner may delete their account', function () {
    app(Ownership::class)->handOver($this->owner, $this->successor);

    $this->actingAs($this->owner->fresh())
        ->delete(route('profile.destroy'), ['password' => 'Correct-Horse-7'])
        ->assertRedirect('/');

    expect(Member::query()->whereKey($this->owner->id)->exists())->toBeFalse()
        ->and(Member::owner()?->id)->toBe($this->successor->id);
});

test('the service refuses a successor who can\'t receive it', function () {
    $banned = Member::factory()->create(['banned_at' => now()]);

    expect(fn () => app(Ownership::class)->handOver($this->owner, $banned))
        ->toThrow(ValidationException::class);
    expect(Member::owner()?->id)->toBe($this->owner->id);
});
