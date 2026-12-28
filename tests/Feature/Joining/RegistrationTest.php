<?php

use App\Models\Invite;
use App\Models\JoinRequest;
use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

describe('through an Invite', function () {
    test('the Invite link shows the registration form', function () {
        $invite = Invite::factory()->create();

        $this->get(route('invites.accept', $invite->code))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('join/Join')
                ->where('mode', 'invite')
                ->where('code', $invite->code));
    });

    test('registering creates a verified Member, logs them in and counts one use', function () {
        $invite = Invite::factory()->create(['max_uses' => 3]);

        $this->post(route('invites.register', $invite->code), registration(['username' => 'Ada_L']))
            ->assertRedirect(route('dashboard'));

        $member = Member::query()->where('email', 'ada@example.com')->sole();
        expect($member->username)->toBe('ada_l')
            ->and($member->display_name)->toBe('Ada Lovelace')
            ->and($member->email_verified_at)->not->toBeNull()
            ->and($member->isOwner())->toBeFalse()
            ->and(Hash::check('Correct-Horse-Battery-9', $member->password))->toBeTrue()
            ->and($invite->fresh()->uses)->toBe(1);

        $this->assertAuthenticatedAs($member);
        $this->get(route('dashboard'))->assertOk();
    });

    test('works under Approval too, without a Join Request', function () {
        app(Settings::class)->set(Setting::JoinPolicy, 'approval');
        $invite = Invite::factory()->create();

        $this->post(route('invites.register', $invite->code), registration())->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('members', ['email' => 'ada@example.com']);
        $this->assertDatabaseCount('join_requests', 0);
    });

    test('an unusable Invite is refused with the reason', function (string $state, string $reason) {
        $invite = match ($state) {
            'expired' => Invite::factory()->expired()->create(),
            'used up' => Invite::factory()->usedUp()->create(),
            'revoked' => Invite::factory()->revoked()->create(),
        };

        $this->get(route('invites.accept', $invite->code))
            ->assertInertia(fn (Assert $page) => $page->where('mode', 'invalid')->where('reason', $reason));

        $this->post(route('invites.register', $invite->code), registration())
            ->assertSessionHasErrors(['invite' => $reason]);

        $this->assertDatabaseMissing('members', ['email' => 'ada@example.com']);
        $this->assertGuest();
    })->with([
        ['expired', 'This Invite has expired.'],
        ['used up', 'This Invite has been used up.'],
        ['revoked', 'This Invite has been revoked.'],
    ]);

    test('an unknown code is refused', function () {
        $this->get(route('invites.accept', 'nope'))->assertInertia(fn (Assert $page) => $page->where('mode', 'invalid'));
        $this->post(route('invites.register', 'nope'), registration())->assertSessionHasErrors('invite');

        $this->assertDatabaseCount('members', 1);
    });

    test('the last use goes to one registration only', function () {
        $invite = Invite::factory()->create(['max_uses' => 1]);

        $this->post(route('invites.register', $invite->code), registration())->assertSessionHasNoErrors();
        auth()->logout();
        $this->post(route('invites.register', $invite->code), registration(['email' => 'grace@example.com', 'username' => 'grace']))
            ->assertSessionHasErrors(['invite' => 'This Invite has been used up.']);

        expect($invite->fresh()->uses)->toBe(1);
    });

    test('a failed validation does not use up the Invite', function () {
        $invite = Invite::factory()->create(['max_uses' => 1]);

        $this->post(route('invites.register', $invite->code), registration(['username' => 'Not valid!']))
            ->assertSessionHasErrors('username');

        expect($invite->fresh()->uses)->toBe(0);
    });
});

describe('the account data', function () {
    test('needs email, Username, Display Name and a confirmed password', function (string $field, mixed $value, string $error) {
        $invite = Invite::factory()->create();

        $this->post(route('invites.register', $invite->code), registration([$field => $value]))
            ->assertSessionHasErrors($error);

        expect($invite->fresh()->uses)->toBe(0);
        $this->assertGuest();
    })->with([
        'no email' => ['email', '', 'email'],
        'bad email' => ['email', 'not-an-email', 'email'],
        'no Username' => ['username', '', 'username'],
        'Username with spaces' => ['username', 'ada lovelace', 'username'],
        'no Display Name' => ['display_name', '', 'display_name'],
        'weak password' => ['password', 'short', 'password'],
        'unconfirmed password' => ['password_confirmation', 'Something-Else-123', 'password'],
    ]);

    test('Usernames and emails are unique, also against pending Join Requests', function (string $field, string $value) {
        Member::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);
        JoinRequest::factory()->create(['username' => 'waiting', 'email' => 'waiting@example.com']);
        $invite = Invite::factory()->create();

        $this->post(route('invites.register', $invite->code), registration([$field => $value]))
            ->assertSessionHasErrors($field);
    })->with([
        'Username of a Member, other case' => ['username', 'TAKEN'],
        'email of a Member' => ['email', 'taken@example.com'],
        'Username of a Join Request' => ['username', 'waiting'],
        'email of a Join Request' => ['email', 'waiting@example.com'],
    ]);
});

describe('under Approval', function () {
    beforeEach(function () {
        app(Settings::class)->set(Setting::JoinPolicy, 'approval');
    });

    test('the join page shows the Join Request form', function () {
        $this->get(route('join'))->assertInertia(fn (Assert $page) => $page->where('mode', 'request'));
    });

    test('registering creates a pending Join Request, not a Member', function () {
        $this->post(route('join.store'), registration())
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('joining.request_sent'));

        $request = JoinRequest::query()->sole();
        expect($request->username)->toBe('ada')
            ->and($request->isPending())->toBeTrue()
            ->and(Hash::check('Correct-Horse-Battery-9', $request->password))->toBeTrue();

        $this->assertDatabaseMissing('members', ['email' => 'ada@example.com']);
        $this->assertGuest();
    });

    test('logging in with a pending Join Request shows that it is pending', function () {
        $this->post(route('join.store'), registration());

        $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'Correct-Horse-Battery-9'])
            ->assertSessionHasErrors(['email' => __('joining.request_pending')]);

        $this->assertGuest();
    });

    test('after a rejection the password is gone, so logging in tells nothing apart', function () {
        $this->post(route('join.store'), registration());
        JoinRequest::query()->sole()->reject();

        expect(JoinRequest::query()->sole()->password)->toBeNull();
        $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'Correct-Horse-Battery-9'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    });

    test('a rejected person can apply again with the same email and username', function () {
        $this->post(route('join.store'), registration());
        JoinRequest::query()->sole()->reject();

        $this->post(route('join.store'), registration())->assertSessionHasNoErrors();

        expect(JoinRequest::query()->pending()->count())->toBe(1);
    });

    test('a rejected person can join through an Invite', function () {
        $this->post(route('join.store'), registration());
        JoinRequest::query()->sole()->reject();
        $invite = Invite::factory()->create();

        $this->post(route('invites.register', $invite->code), registration())->assertRedirect(route('dashboard'));

        expect(Member::query()->where('email', 'ada@example.com')->exists())->toBeTrue();
    });

    test('a pending request still holds its email and username back', function () {
        $this->post(route('join.store'), registration());

        $this->post(route('join.store'), registration())->assertSessionHasErrors(['email', 'username']);
    });

    test('a wrong password reveals nothing about the Join Request', function () {
        $this->post(route('join.store'), registration());

        $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    });

    test('once approved, the applicant logs in normally', function () {
        $this->post(route('join.store'), registration());
        JoinRequest::query()->sole()->approve();

        $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'Correct-Horse-Battery-9'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->get(route('dashboard'))->assertOk();
    });
});

test('joining has a fixed rate limit', function () {
    app(Settings::class)->set(Setting::JoinPolicy, 'approval');

    foreach (range(1, 5) as $attempt) {
        $this->post(route('join.store'), registration(['email' => "ada{$attempt}@example.com", 'username' => "ada{$attempt}"]));
    }

    $this->post(route('join.store'), registration(['email' => 'late@example.com', 'username' => 'late']))->assertTooManyRequests();
    $this->assertDatabaseCount('join_requests', 5);
});
