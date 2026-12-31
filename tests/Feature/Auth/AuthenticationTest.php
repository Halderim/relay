<?php

use App\Models\Member;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('members can authenticate using the login screen', function () {
    $member = Member::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $member->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));
});

test('members with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $member = Member::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $member->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $member->id);
    $this->assertGuest();
});

test('members can not authenticate with invalid password', function () {
    $member = Member::factory()->create();

    $this->post(route('login.store'), [
        'email' => $member->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('members can logout', function () {
    $member = Member::factory()->create();

    $response = $this->actingAs($member)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('members are rate limited', function () {
    $member = Member::factory()->create();

    $attempt = fn (string $email) => $this->post(route('login.store'), [
        'email' => $email,
        'password' => 'wrong-password',
    ]);

    foreach (range(1, 5) as $ignored) {
        $attempt($member->email)->assertRedirect();
    }

    $attempt($member->email)->assertTooManyRequests();
    // Another spelling of the same address has no attempts of its own.
    $attempt(mb_strtoupper($member->email))->assertTooManyRequests();
    $attempt('someone-else@example.com')->assertRedirect();
});
