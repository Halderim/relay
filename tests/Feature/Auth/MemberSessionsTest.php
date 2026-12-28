<?php

use App\Access\Permission;
use App\Members\Sessions;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->member = Member::factory()->create(['email' => 'ada@example.com', 'password' => 'Correct-Horse-Battery-9']);
    $this->sessions = app(Sessions::class);
});

/**
 * A session stored by the configured handler, as Redis would hold one.
 */
function storedSession(string $id): void
{
    app('session')->driver()->getHandler()->write($id, serialize(['_token' => 'x']));
}

function sessionExists(string $id): bool
{
    return app('session')->driver()->getHandler()->read($id) !== '';
}

test('a logged-in Member\'s request lists its session', function () {
    $this->actingAs($this->member)->get(route('dashboard'));

    expect($this->sessions->ids($this->member->id))->toBe([session()->getId()]);
});

test('a session is listed once, and only the newest are kept', function () {
    $this->sessions->remember($this->member->id, 'phone');
    $this->sessions->remember($this->member->id, 'phone');
    expect($this->sessions->ids($this->member->id))->toBe(['phone']);

    foreach (range(1, 25) as $i) {
        $this->sessions->remember($this->member->id, "s{$i}");
    }
    expect($this->sessions->ids($this->member->id))->toHaveCount(20)
        ->and($this->sessions->ids($this->member->id)[19])->toBe('s25');
});

test('logging in lists the session as regenerated at login, not the one before', function () {
    $this->get(route('login'));
    $before = session()->getId();

    $this->post(route('login.store'), ['email' => 'ada@example.com', 'password' => 'Correct-Horse-Battery-9']);

    expect($this->sessions->ids($this->member->id))->toBe([session()->getId()])
        ->and(session()->getId())->not->toBe($before);
});

test('ending a Member\'s sessions destroys every listed one through the session handler, and only theirs', function () {
    storedSession('phone');
    storedSession('laptop');
    storedSession('someone-elses');
    $this->sessions->remember($this->member->id, 'phone');
    $this->sessions->remember($this->member->id, 'laptop');

    $this->sessions->end($this->member->id);

    expect(sessionExists('phone'))->toBeFalse()
        ->and(sessionExists('laptop'))->toBeFalse()
        ->and(sessionExists('someone-elses'))->toBeTrue()
        ->and($this->sessions->ids($this->member->id))->toBe([]);
});

test('a Ban ends the Member\'s sessions with a driver other than the database', function () {
    storedSession('phone');
    $this->sessions->remember($this->member->id, 'phone');
    $moderator = memberWith(Role::factory()->granting(Permission::BanMembers)->create(['rank' => 5]));

    $this->actingAs($moderator)->post(route('members.ban', $this->member), ['reason' => 'spam'])->assertRedirect();

    expect(sessionExists('phone'))->toBeFalse();
});

test('deleting the account ends its sessions too', function () {
    storedSession('phone');
    $this->sessions->remember($this->member->id, 'phone');

    $this->actingAs($this->member)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-Battery-9']);

    expect(sessionExists('phone'))->toBeFalse()
        ->and($this->sessions->ids($this->member->id))->toBe([]);
});

test('sessions end only once the transaction commits, and not at all if it rolls back', function () {
    storedSession('phone');
    $this->sessions->remember($this->member->id, 'phone');

    rescue(fn () => DB::transaction(function (): void {
        $this->sessions->end($this->member->id);

        throw new RuntimeException('The Ban failed.');
    }), report: false);

    expect(sessionExists('phone'))->toBeTrue()
        ->and($this->sessions->ids($this->member->id))->toBe(['phone']);

    DB::transaction(function (): void {
        $this->sessions->end($this->member->id);

        expect(sessionExists('phone'))->toBeTrue();
    });

    expect(sessionExists('phone'))->toBeFalse();
});
