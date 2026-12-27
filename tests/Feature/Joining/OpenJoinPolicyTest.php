<?php

use App\Models\Invite;
use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    configureMail();
    app(Settings::class)->set(Setting::JoinPolicy, 'open');
});

test('the join page offers registration and the login page links to it', function () {
    $this->get(route('join'))->assertInertia(fn (Assert $page) => $page->where('mode', 'open'));
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('joinPolicy', 'open'));
});

test('registering creates an unverified Member and sends the verification email', function () {
    Notification::fake();

    $this->post(route('join.store'), registration())->assertRedirect(route('verification.notice'));

    $member = Member::query()->where('email', 'ada@example.com')->sole();
    expect($member->email_verified_at)->toBeNull();
    $this->assertAuthenticatedAs($member);
    Notification::assertSentTo($member, VerifyEmail::class);
    $this->assertDatabaseCount('join_requests', 0);
});

test('the Instance cannot be used before the email is verified', function () {
    Notification::fake();
    $this->post(route('join.store'), registration());

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));

    $member = Member::query()->where('email', 'ada@example.com')->sole();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $member->id,
        'hash' => sha1($member->email),
    ]);
    $this->get($url);

    expect($member->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->get(route('dashboard'))->assertOk();
});

test('invited Members skip verification under Open too', function () {
    $invite = Invite::factory()->create();

    $this->post(route('invites.register', $invite->code), registration())->assertRedirect(route('dashboard'));

    expect(Member::query()->where('email', 'ada@example.com')->sole()->hasVerifiedEmail())->toBeTrue();
});
