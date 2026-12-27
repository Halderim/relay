<?php

use App\Models\Member;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

/**
 * The current code of the Member's authenticator app.
 */
function currentCode(Member $member): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($member->fresh()->two_factor_secret));
}

beforeEach(function () {
    $this->member = Member::factory()->create(['password' => 'Correct-Horse-7']);
    // Managing two-factor authentication asks for the password first.
    $this->actingAs($this->member)->withSession(['auth.password_confirmed_at' => time()]);
});

test('a Member turns two-factor authentication on, confirms it with a code, and gets recovery codes', function () {
    $this->postJson(route('two-factor.enable'))->assertOk();

    $member = $this->member->fresh();
    expect($member->two_factor_secret)->not->toBeNull()
        ->and($member->two_factor_confirmed_at)->toBeNull()
        ->and($member->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $this->getJson(route('two-factor.qr-code'))->assertOk()->assertJsonStructure(['svg', 'url']);

    $this->postJson(route('two-factor.confirm'), ['code' => currentCode($member)])->assertOk();

    expect($this->member->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $codes = $this->getJson(route('two-factor.recovery-codes'))->assertOk()->json();
    expect($codes)->toHaveCount(8);
});

test('a wrong code doesn\'t confirm it', function () {
    $this->postJson(route('two-factor.enable'));

    $this->postJson(route('two-factor.confirm'), ['code' => '000000'])->assertUnprocessable();

    expect($this->member->fresh()->two_factor_confirmed_at)->toBeNull();
});

test('new recovery codes replace the old ones', function () {
    $this->postJson(route('two-factor.enable'));
    $before = $this->getJson(route('two-factor.recovery-codes'))->json();

    $this->postJson(route('two-factor.regenerate-recovery-codes'))->assertOk();

    expect($this->getJson(route('two-factor.recovery-codes'))->json())->not->toBe($before);
});

test('a Member turns two-factor authentication off', function () {
    $this->postJson(route('two-factor.enable'));
    $this->postJson(route('two-factor.confirm'), ['code' => currentCode($this->member)]);

    $this->deleteJson(route('two-factor.disable'))->assertOk();

    $member = $this->member->fresh();
    expect($member->two_factor_secret)->toBeNull()
        ->and($member->two_factor_confirmed_at)->toBeNull();
});

test('managing it needs the password confirmed', function () {
    $this->actingAs(Member::factory()->create())->withSession([]);

    $this->flushSession();
    $this->postJson(route('two-factor.enable'))->assertStatus(423);
});

describe('logging in', function () {
    beforeEach(function () {
        $this->postJson(route('two-factor.enable'));
        $this->postJson(route('two-factor.confirm'), ['code' => currentCode($this->member)]);
        auth()->logout();
        $this->flushSession();

        $this->post(route('login.store'), ['email' => $this->member->email, 'password' => 'Correct-Horse-7'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    });

    test('asks for a code from the authenticator app', function () {
        // Fortify remembers the code used to confirm as spent (replay protection).
        Cache::flush();

        $this->post(route('two-factor.login.store'), ['code' => currentCode($this->member)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->member);
    });

    test('accepts a recovery code once', function () {
        $code = $this->member->fresh()->recoveryCodes()[0];

        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->member);
        expect($this->member->fresh()->recoveryCodes())->not->toContain($code);
    });

    test('refuses a wrong code', function () {
        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
    });
});
