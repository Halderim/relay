<?php

use App\Attachments\UploadLimits;
use App\Mail\MailSettings;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FreshInstance;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Until Setup is complete every page redirects to it, so feature tests start
        // on an Instance that already has an Owner. Tests using FreshInstance opt out.
        if (! in_array(FreshInstance::class, class_uses_recursive($this), true)) {
            Member::factory()->owner()->create();
        }

        // The upload limits of the shipped stack (docker/php.ini), not those of
        // whatever PHP runs the tests: CI runners keep PHP's 2 MB default.
        // Tests about the limits bind their own.
        app()->instance(UploadLimits::class, new UploadLimits(fileBytes: 100 * 1024 * 1024, requestBytes: 256 * 1024 * 1024));
    })
    ->in('Feature');

// The Admin Panel tests are about the panel's pages, not about two-factor
// authentication, which is required there by default; Auth/AdministratorTwoFactorTest
// covers that requirement with the default on.
pest()->beforeEach(fn () => app(Settings::class)->set(Setting::RequireAdminTwoFactor, false))
    ->in('Feature/Admin');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * The Owner that the default feature test setup creates.
 */
function owner(): Member
{
    $owner = Member::owner();

    if ($owner === null) {
        throw new LogicException('This test runs on a fresh Instance, which has no Owner.');
    }

    return $owner;
}

/**
 * A Member holding the given Roles (and, implicitly, Everyone).
 */
function memberWith(Role ...$roles): Member
{
    $member = Member::factory()->create();
    $member->roles()->attach(array_map(fn (Role $role) => $role->id, $roles));

    return $member->fresh() ?? $member;
}

/**
 * Valid account data for joining, with overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registration(array $overrides = []): array
{
    return [
        'email' => 'ada@example.com',
        'username' => 'ada',
        'display_name' => 'Ada Lovelace',
        'password' => 'Correct-Horse-Battery-9',
        'password_confirmation' => 'Correct-Horse-Battery-9',
        ...$overrides,
    ];
}

/**
 * Store an SMTP configuration, by default with a recorded successful test send,
 * so mail counts as configured and Open can be chosen.
 */
function configureMail(bool $tested = true): void
{
    $smtp = ['host' => 'smtp.example.com', 'port' => 587, 'scheme' => 'smtp', 'username' => 'chat', 'password' => 'secret'];

    app(Settings::class)->setMany([
        'smtp_host' => $smtp['host'],
        'smtp_port' => $smtp['port'],
        'smtp_scheme' => $smtp['scheme'],
        'smtp_username' => $smtp['username'],
        'smtp_password' => $smtp['password'],
        'mail_from_address' => 'chat@example.com',
    ]);

    if ($tested) {
        app(MailSettings::class)->recordSuccessfulTest($smtp);
    }
}

/**
 * Broadcast through a Reverb connection with known credentials, as the stack does.
 */
function useReverb(array $options = []): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
        'broadcasting.connections.reverb.options' => [
            'host' => '127.0.0.1',
            'port' => 1,
            'scheme' => 'http',
            'useTLS' => false,
            ...$options,
        ],
    ]);

    // The channel rules were registered on the broadcaster of the boot-time config.
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');
}
