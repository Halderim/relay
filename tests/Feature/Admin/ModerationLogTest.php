<?php

use App\Access\Permission;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\ModerationLog\Pages\ListModerationLog;
use App\Models\Member;
use App\Models\ModerationLogEntry;
use App\Models\Role;
use App\Moderation\Moderation;
use App\Moderation\ModerationAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->moderators = Role::factory()->granting(
        Permission::AccessAdminPanel,
        Permission::TimeoutMembers,
        Permission::BanMembers,
    )->create();
    $this->moderator = memberWith($this->moderators);
    $this->member = Member::factory()->create(['display_name' => 'Ada']);
});

test('moderators with Admin Panel access see the Moderation Log, newest first', function () {
    $moderation = app(Moderation::class);
    $moderation->timeout($this->moderator, $this->member, now()->addHour(), 'cool down');
    $this->travel(1)->minute();
    $moderation->ban($this->moderator, $this->member, 'repeat');

    $entries = ModerationLogEntry::query()->orderByDesc('created_at')->get();
    $this->actingAs($this->moderator);

    Livewire::test(ListModerationLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords($entries, inOrder: true)
        ->assertSee('cool down')
        ->assertSee('Ada');
});

test('the Log can be filtered by action', function () {
    $moderation = app(Moderation::class);
    $moderation->timeout($this->moderator, $this->member, now()->addHour());
    $moderation->ban($this->moderator, $this->member);
    $this->actingAs($this->moderator);

    Livewire::test(ListModerationLog::class)
        ->filterTable('action', ModerationAction::Ban->value)
        ->assertCanSeeTableRecords(ModerationLogEntry::query()->where('action', 'ban')->get())
        ->assertCanNotSeeTableRecords(ModerationLogEntry::query()->where('action', 'timeout')->get());
});

test('Admin Panel users who don\'t moderate can\'t open the Log', function () {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()))
        ->get('/admin/moderation-log')
        ->assertForbidden();
});

test('a moderator lifts a Timeout in the Admin Panel, which is logged', function () {
    $this->member->forceFill(['timeout_until' => now()->addDay()])->save();
    $this->actingAs($this->moderator);

    Livewire::test(ListMembers::class)
        ->assertTableActionHidden('edit', $this->member)
        ->callAction(TestAction::make('liftTimeout')->table($this->member))
        ->assertNotified();

    expect($this->member->fresh()->isInTimeout())->toBeFalse()
        ->and(ModerationLogEntry::query()->sole()->action)->toBe(ModerationAction::LiftTimeout);
});

test('a moderator lifts a Ban, after which the Member can log in again', function () {
    $this->member->forceFill(['banned_at' => now(), 'password' => 'Correct-Horse-7'])->save();
    $this->actingAs($this->moderator);

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('liftBan')->table($this->member))
        ->assertNotified();

    expect($this->member->fresh()->isBanned())->toBeFalse()
        ->and(ModerationLogEntry::query()->sole()->action)->toBe(ModerationAction::LiftBan);

    auth()->logout();
    $this->post(route('login.store'), ['email' => $this->member->email, 'password' => 'Correct-Horse-7'])->assertRedirect(route('dashboard'));
});

test('lifting is offered only where it applies and the rank allows it', function () {
    $senior = memberWith(Role::factory()->create());
    $senior->forceFill(['banned_at' => now()])->save();
    $this->member->forceFill(['timeout_until' => now()->addDay()])->save();
    $this->actingAs($this->moderator);

    Livewire::test(ListMembers::class)
        ->assertActionHidden(TestAction::make('liftBan')->table($senior))
        ->assertActionHidden(TestAction::make('liftBan')->table($this->member))
        ->assertActionVisible(TestAction::make('liftTimeout')->table($this->member));
});
