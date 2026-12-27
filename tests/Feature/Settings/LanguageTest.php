<?php

use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function setDefaultLanguage(string $locale): void
{
    app(Settings::class)->set(Setting::DefaultLanguage, $locale);
}

test('guests get the Instance default, English unless set', function () {
    $this->get(route('login'))
        ->assertSee('<html lang="en"', escape: false)
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en')->where('translations.chat.loading_older', 'Loading older Messages…'));

    setDefaultLanguage('de');

    $this->get(route('login'))
        ->assertSee('<html lang="de"', escape: false)
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'de')->where('translations.chat.loading_older', __('chat.loading_older', locale: 'de')));
});

test('a Member without a choice follows the Instance default', function () {
    setDefaultLanguage('de');

    $this->actingAs(Member::factory()->create(['locale' => null]))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'de'));
});

test('a Member\'s own language overrides the Instance default', function (string $default, string $own) {
    setDefaultLanguage($default);

    $this->actingAs(Member::factory()->create(['locale' => $own]))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', $own));
})->with([
    'German Member on an English Instance' => ['en', 'de'],
    'English Member on a German Instance' => ['de', 'en'],
]);

test('server messages follow the language too', function () {
    setDefaultLanguage('de');

    $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'Diese Zugangsdaten stimmen nicht mit unseren Daten überein.']);
});

test('the Admin Panel follows the Member\'s language', function () {
    app(Settings::class)->set(Setting::RequireAdminTwoFactor, false);
    $owner = owner();
    $owner->forceFill(['locale' => 'de'])->save();

    $this->actingAs($owner)->get('/admin/settings')->assertOk()->assertSee('Einstellungen');
});

test('Members choose their language in the profile, or go back to the default', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => $member->username, 'display_name' => $member->display_name, 'email' => $member->email, 'locale' => 'de'])
        ->assertSessionHasNoErrors();
    expect($member->fresh()->locale)->toBe('de');

    $this->patch(route('profile.update'), ['username' => $member->username, 'display_name' => $member->display_name, 'email' => $member->email, 'locale' => ''])
        ->assertSessionHasNoErrors();
    expect($member->fresh()->locale)->toBeNull();

    $this->patch(route('profile.update'), ['username' => $member->username, 'display_name' => $member->display_name, 'email' => $member->email, 'locale' => 'fr'])
        ->assertSessionHasErrors('locale');
});

test('emails go out in the recipient\'s language', function () {
    Notification::fake();
    setDefaultLanguage('de');
    $german = Member::factory()->unverified()->create(['locale' => null]);
    $english = Member::factory()->unverified()->create(['locale' => 'en']);

    $german->sendEmailVerificationNotification();
    $english->sendEmailVerificationNotification();

    Notification::assertSentTo($german, VerifyEmail::class, fn ($notification, $channels, $notifiable, $locale) => $locale === 'de');
    Notification::assertSentTo($english, VerifyEmail::class, fn ($notification, $channels, $notifiable, $locale) => $locale === 'en');

    // Rendered in that locale, the mail is German.
    app()->setLocale('de');
    expect((new VerifyEmail)->toMail($german)->subject)->toBe('Bestätige deine E-Mail-Adresse');
});
