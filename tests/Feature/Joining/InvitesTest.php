<?php

use App\Access\Permission;
use App\Models\Invite;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function inviter(): Member
{
    return memberWith(Role::factory()->granting(Permission::CreateInvites)->create());
}

describe('creating Invites', function () {
    test('needs the create Invites Permission', function () {
        $this->actingAs(Member::factory()->create());

        $this->post(route('invites.store'))->assertForbidden();
        $this->get(route('invites.index'))->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', false)
            ->where('sidebar.canCreateInvites', false));

        $this->assertDatabaseCount('invites', 0);
    });

    test('with the Permission, an Invite without limits', function () {
        $member = inviter();
        $this->actingAs($member);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('sidebar.canCreateInvites', true));
        $this->post(route('invites.store'), ['expires_in' => null, 'max_uses' => null])->assertSessionHasNoErrors();

        $invite = Invite::query()->sole();
        expect($invite->creator_id)->toBe($member->id)
            ->and($invite->expires_at)->toBeNull()
            ->and($invite->max_uses)->toBeNull()
            ->and($invite->code)->toHaveLength(16);
    });

    test('with an expiry and a maximum number of uses', function () {
        Carbon::setTestNow('2026-12-27 12:00:00');
        $this->actingAs(inviter());

        $this->post(route('invites.store'), ['expires_in' => 1440, 'max_uses' => 5])->assertSessionHasNoErrors();

        $invite = Invite::query()->sole();
        expect($invite->expires_at->toDateTimeString())->toBe('2026-12-28 12:00:00')
            ->and($invite->max_uses)->toBe(5);
    });

    test('only with the offered expiries and limits', function (array $input, string $field) {
        $this->actingAs(inviter());

        $this->post(route('invites.store'), $input)->assertSessionHasErrors($field);

        $this->assertDatabaseCount('invites', 0);
    })->with([
        'odd expiry' => [['expires_in' => 7], 'expires_in'],
        'negative expiry' => [['expires_in' => -30], 'expires_in'],
        'odd limit' => [['max_uses' => 3], 'max_uses'],
        'zero limit' => [['max_uses' => 0], 'max_uses'],
    ]);

    test('has a fixed rate limit', function () {
        $this->actingAs(inviter());

        foreach (range(1, 5) as $ignored) {
            $this->post(route('invites.store'))->assertSessionHasNoErrors();
        }

        $this->post(route('invites.store'))->assertTooManyRequests();
        $this->assertDatabaseCount('invites', 5);
    });
});

describe('listing and revoking', function () {
    test('Members see only the Invites they created, with their state', function () {
        $member = inviter();
        $active = Invite::factory()->for($member, 'creator')->create(['max_uses' => 5, 'uses' => 2]);
        Invite::factory()->for($member, 'creator')->revoked()->create();
        Invite::factory()->create();

        $this->actingAs($member)
            ->get(route('invites.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invites/Index')
                ->has('invites', 2)
                ->where('invites.1.url', route('invites.accept', $active->code))
                ->where('invites.1.uses', 2)
                ->where('invites.1.max_uses', 5)
                ->where('invites.1.state', 'usable')
                ->where('invites.0.state', 'revoked'));
    });

    test('Members can revoke their own Invites, even without the Permission any more', function () {
        $member = Member::factory()->create();
        $invite = Invite::factory()->for($member, 'creator')->create();

        $this->actingAs($member)->delete(route('invites.destroy', $invite))->assertSessionHasNoErrors();

        expect($invite->fresh()->revoked_at)->not->toBeNull();
    });

    test('nobody can revoke someone else\'s Invite', function () {
        $invite = Invite::factory()->create();

        $this->actingAs(inviter())->delete(route('invites.destroy', $invite))->assertForbidden();

        expect($invite->fresh()->revoked_at)->toBeNull();
    });
});
