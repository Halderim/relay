<?php

use App\Access\Permission;
use App\Filament\Pages\Settings as SettingsPage;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

function administrator(): Member
{
    return memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create());
}

function withConfirmedTwoFactor(Member $member): Member
{
    $member->forceFill([
        'two_factor_secret' => encrypt('SECRETSECRETSECR'),
        'two_factor_recovery_codes' => encrypt(json_encode(['a-b'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $member->fresh() ?? $member;
}

test('the requirement is on by default', function () {
    expect(app(Settings::class)->bool(Setting::RequireAdminTwoFactor))->toBeTrue();
});

test('an Administrator without two-factor authentication is sent to set it up before reaching the Admin Panel', function (string $path) {
    $this->actingAs(administrator())->get($path)->assertRedirect(route('security.edit'));
})->with(['/admin', '/admin/members', '/admin/settings']);

test('the Owner too', function () {
    $this->actingAs(owner())->get('/admin')->assertRedirect(route('security.edit'));
});

test('the security page says why', function () {
    $this->actingAs(administrator())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('twoFactorRequired', true));
});

test('a turned-on but unconfirmed setup doesn\'t count', function () {
    $admin = administrator();
    $admin->forceFill(['two_factor_secret' => encrypt('SECRETSECRETSECR')])->save();

    $this->actingAs($admin->fresh())->get('/admin')->assertRedirect(route('security.edit'));
});

test('with two-factor authentication confirmed, the Admin Panel opens', function () {
    $this->actingAs(withConfirmedTwoFactor(administrator()))->get('/admin')->assertOk();
});

test('Members without Admin Panel access aren\'t asked, and still can\'t enter', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('twoFactorRequired', false));
    $this->get('/admin')->assertForbidden();
});

test('with the Setting off, Administrators enter without it', function () {
    app(Settings::class)->set(Setting::RequireAdminTwoFactor, false);

    $this->actingAs(administrator())->get('/admin')->assertOk();
});

test('the Admin Panel switches the requirement', function () {
    $this->actingAs(withConfirmedTwoFactor(owner()));

    Livewire::test(SettingsPage::class)
        ->assertFormSet(['require_admin_two_factor' => true])
        ->fillForm(['require_admin_two_factor' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->bool(Setting::RequireAdminTwoFactor))->toBeFalse();
});
