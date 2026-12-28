<?php

use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Redis;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\FreshInstance;

uses(FreshInstance::class);

test('a fresh Instance redirects every page to Setup', function (string $path) {
    $this->get($path)->assertRedirect(route('setup'));
})->with(['/', '/login', '/dashboard', '/settings/profile', '/admin']);

test('a fresh Instance shows the Setup page', function () {
    $this->get(route('setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('setup/Setup')
            ->where('translations.setup.title', 'Set up your Instance'));
});

test('the health endpoint is not redirected to Setup', function () {
    Redis::shouldReceive('connection->ping')->andReturn(true);

    $this->getJson('/up')->assertOk();
});

function setupInput(array $overrides = []): array
{
    return [
        'instance_name' => 'Gaming Clan',
        'email' => 'owner@example.com',
        'username' => 'Boss',
        'display_name' => 'The Boss',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$overrides,
    ];
}

test('completing Setup logs the Owner in and takes them to the Admin Panel', function () {
    $this->post(route('setup.store'), setupInput())
        ->assertRedirect('/admin');

    $this->assertAuthenticated();

    // Two-factor authentication comes first, by default, without asking for the password again.
    $this->get('/admin')->assertRedirect(route('security.edit'));
    $this->get(route('security.edit'))->assertOk();

    app(Settings::class)->set(Setting::RequireAdminTwoFactor, false);
    $this->get('/admin')->assertOk()->assertSee('Gaming Clan');
});

test('completing Setup from the chat client leaves it with a full page load into the Admin Panel', function () {
    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('setup.store'), setupInput())
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/admin'));
});

test('completing Setup names the Instance and creates the Owner', function () {
    $this->post(route('setup.store'), setupInput());

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('name', 'Gaming Clan')
            ->where('auth.member.username', 'boss')
            ->where('auth.member.display_name', 'The Boss')
            ->where('auth.member.email', 'owner@example.com'));
});

test('the Owner can log out and log in again with email and password', function () {
    $this->post(route('setup.store'), setupInput());

    $this->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => 'owner@example.com', 'password' => 'password']);
    $this->assertAuthenticated();
});

test('Setup validates its input', function (array $input, string $field) {
    $this->post(route('setup.store'), setupInput($input))
        ->assertSessionHasErrors($field);

    $this->assertGuest();
    $this->get('/')->assertRedirect(route('setup'));
})->with([
    'missing Instance name' => [['instance_name' => ''], 'instance_name'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'Username with spaces' => [['username' => 'the boss'], 'username'],
    'missing Display Name' => [['display_name' => ''], 'display_name'],
    'unconfirmed password' => [['password_confirmation' => 'other'], 'password'],
]);

test('Setup is locked once it has been completed', function () {
    $this->post(route('setup.store'), setupInput());
    $this->post(route('logout'));

    $this->get(route('setup'))->assertNotFound();
    $this->post(route('setup.store'), setupInput(['email' => 'intruder@example.com', 'username' => 'intruder']))
        ->assertNotFound();

    $this->post(route('login.store'), ['email' => 'intruder@example.com', 'password' => 'password']);
    $this->assertGuest();
});

test('the web app manifest is served before Setup, where the browser asks for it', function () {
    $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('name', 'Chat');
    $this->get(route('dashboard'))->assertRedirect(route('setup'));
});
