<?php

use App\Filament\Pages\Settings as SettingsPage;
use App\Joining\JoinPolicy;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

test('the Join Policy defaults to Invite-only', function () {
    expect(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::InviteOnly);

    $this->actingAs(owner());
    Livewire::test(SettingsPage::class)->assertFormSet(['join_policy' => 'invite_only']);
});

test('Administrators can switch the Join Policy to Approval and back', function () {
    $this->actingAs(owner());

    Livewire::test(SettingsPage::class)
        ->fillForm(['join_policy' => 'approval'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::Approval);

    Livewire::test(SettingsPage::class)
        ->fillForm(['join_policy' => 'invite_only'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::InviteOnly);
});

test('Open stays locked until email sending can be tested (ticket 09)', function () {
    $this->actingAs(owner());

    Livewire::test(SettingsPage::class)
        ->fillForm(['join_policy' => 'open'])
        ->call('save')
        ->assertHasFormErrors(['join_policy']);

    expect(fn () => app(Settings::class)->set(Setting::JoinPolicy, 'open'))->toThrow(ValidationException::class)
        ->and(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::InviteOnly);
});

test('the login page offers joining only under Approval', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRequestToJoin', false));

    app(Settings::class)->set(Setting::JoinPolicy, 'approval');

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canRequestToJoin', true));
});

test('under Invite-only, the join page explains that an Invite is needed and takes no Join Requests', function () {
    $this->get(route('join'))->assertInertia(fn (Assert $page) => $page->component('join/Join')->where('mode', 'closed'));

    $this->post(route('join.store'), registration())->assertSessionHasErrors('email');

    $this->assertDatabaseCount('join_requests', 0);
});

test('signed-in Members are sent away from the join pages', function () {
    $this->actingAs(owner())->get(route('join'))->assertRedirect(route('dashboard'));
});
