<?php

use App\Models\Member;

function withTwoFactor(): Member
{
    $member = Member::factory()->create(['username' => 'ada', 'display_name' => 'Ada', 'email' => 'ada@example.com']);
    $member->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['a', 'b'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $member;
}

const ADA_CONFIRMATION = 'Turn off two-factor authentication for Ada (ada, ada@example.com)?';

test('after confirming, it turns two-factor authentication off for the Member named by email or username', function (string $identifier) {
    $member = withTwoFactor();

    $this->artisan('members:reset-two-factor', ['member' => $identifier])
        ->expectsConfirmation(ADA_CONFIRMATION, 'yes')
        ->expectsOutputToContain('Two-factor authentication is off')
        ->assertSuccessful();

    expect($member->fresh())
        ->two_factor_secret->toBeNull()
        ->two_factor_recovery_codes->toBeNull()
        ->two_factor_confirmed_at->toBeNull();
})->with(['email' => 'ada@example.com', 'username' => 'ADA']);

test('--force skips the confirmation', function () {
    $member = withTwoFactor();

    $this->artisan('members:reset-two-factor', ['member' => 'ada', '--force' => true])->assertSuccessful();

    expect($member->fresh()->two_factor_secret)->toBeNull();
});

test('declining changes nothing', function () {
    $member = withTwoFactor();

    $this->artisan('members:reset-two-factor', ['member' => 'ada'])
        ->expectsConfirmation(ADA_CONFIRMATION, 'no')
        ->expectsOutput('Nothing changed.')
        ->assertFailed();

    expect($member->fresh()->two_factor_secret)->not->toBeNull();
});

test('an unknown Member is reported', function () {
    withTwoFactor();

    $this->artisan('members:reset-two-factor', ['member' => 'nobody'])
        ->expectsOutput('No Member has the email address or username "nobody".')
        ->assertFailed();
});

test('a Member without two-factor authentication is left as they are', function () {
    Member::factory()->create(['username' => 'bob', 'display_name' => 'Bob', 'email' => 'bob@example.com']);

    $this->artisan('members:reset-two-factor', ['member' => 'bob'])
        ->expectsOutput("Bob (bob, bob@example.com) doesn't use two-factor authentication. Nothing changed.")
        ->assertSuccessful();
});
