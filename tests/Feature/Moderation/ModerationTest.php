<?php

use App\Access\Permission;
use App\Events\MemberModerated;
use App\Events\MessageDeleted;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\DirectConversation;
use App\Models\Invite;
use App\Models\Member;
use App\Models\Message;
use App\Models\ModerationLogEntry;
use App\Models\Role;
use App\Moderation\ModerationAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->moderators = Role::factory()->granting(
        Permission::DeleteOthersMessages,
        Permission::TimeoutMembers,
        Permission::BanMembers,
    )->create(['name' => 'Moderators']);
    $this->moderator = memberWith($this->moderators);
    $this->peer = memberWith($this->moderators);
    // Created later, so ranked above the Moderators.
    $this->senior = memberWith(Role::factory()->create(['name' => 'Admins']));
    $this->member = Member::factory()->create(['display_name' => 'Ada']);
    $this->channel = Channel::factory()->create();
});

function postIn(Channel $channel, Member $author, string $body = 'something'): Message
{
    return Message::factory()->for($channel)->for($author, 'author')->create(['body' => $body]);
}

test('the Moderation Log has no column that could hold content', function () {
    expect(Schema::getColumnListing('moderation_log'))
        ->toEqualCanonicalizing(['id', 'actor_id', 'target_id', 'action', 'reason', 'until', 'created_at']);
});

describe('deleting others\' Messages', function () {
    test('a moderator erases another Member\'s Message for good; the Log records who and why, not what', function () {
        Event::fake([MessageDeleted::class]);
        $message = postIn($this->channel, $this->member, 'a very secret sentence');

        $this->actingAs($this->moderator)
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $message]), ['reason' => 'spam'])
            ->assertOk();

        expect(Message::query()->whereKey($message->id)->exists())->toBeFalse();
        $entry = ModerationLogEntry::query()->sole();
        expect($entry->action)->toBe(ModerationAction::DeleteMessage)
            ->and($entry->actor_id)->toBe($this->moderator->id)
            ->and($entry->target_id)->toBe($this->member->id)
            ->and($entry->reason)->toBe('spam')
            ->and(json_encode(DB::table('moderation_log')->first()))->not->toContain('secret');
        Event::assertDispatched(MessageDeleted::class);
    });

    test('deleting one\'s own Message is no moderation action', function () {
        $message = postIn($this->channel, $this->moderator);

        $this->actingAs($this->moderator)->deleteJson(route('channels.messages.destroy', [$this->channel, $message]))->assertOk();

        expect(ModerationLogEntry::query()->count())->toBe(0);
    });

    test('needs the Permission', function () {
        $message = postIn($this->channel, $this->member);

        $this->actingAs(Member::factory()->create())
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $message]))
            ->assertForbidden();

        expect(Message::query()->whereKey($message->id)->exists())->toBeTrue();
    });

    test('is refused against an equal, a superior and the Owner', function (string $author) {
        $message = postIn($this->channel, $author === 'owner' ? owner() : $this->{$author});

        $this->actingAs($this->moderator)
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $message]))
            ->assertForbidden();

        expect(ModerationLogEntry::query()->count())->toBe(0);
    })->with(['peer', 'senior', 'owner']);

    test('a Message of the Deleted Member has no rank to beat', function () {
        $message = Message::factory()->for($this->channel)->create(['member_id' => null]);

        $this->actingAs($this->moderator)->deleteJson(route('channels.messages.destroy', [$this->channel, $message]))->assertOk();

        expect(ModerationLogEntry::query()->sole()->target_id)->toBeNull();
    });

    test('a Channel Override can take the Permission away in one Channel', function () {
        ChannelOverride::factory()->for($this->channel)->for($this->moderators)->create(['deny' => [Permission::DeleteOthersMessages->value]]);
        $message = postIn($this->channel, $this->member);

        $this->actingAs($this->moderator)->deleteJson(route('channels.messages.destroy', [$this->channel, $message]))->assertForbidden();
    });

    test('the Channel page tells the client what the reader may moderate and every listed Member\'s rank', function () {
        $this->actingAs($this->moderator)->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('moderation.rank', $this->moderators->rank)
                ->where('moderation.canDeleteOthers', true)
                ->where('moderation.canTimeout', true)
                ->where('moderation.canBan', true)
                ->where('members', fn ($members) => collect($members)->firstWhere('id', $this->member->id)['rank'] === 0));
    });
});

describe('Timeout', function () {
    test('a moderator puts a Member in Timeout until a chosen time, logged with the end', function () {
        Event::fake([MemberModerated::class]);
        $until = now()->addHour()->startOfSecond();

        $this->actingAs($this->moderator)
            ->post(route('members.timeout', $this->member), ['until' => $until->toIso8601String(), 'reason' => 'cool down'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        expect($this->member->fresh()->isInTimeout())->toBeTrue();
        $entry = ModerationLogEntry::query()->sole();
        expect($entry->action)->toBe(ModerationAction::Timeout)
            ->and($entry->until->equalTo($until))->toBeTrue()
            ->and($entry->reason)->toBe('cool down');
        Event::assertDispatched(MemberModerated::class, fn (MemberModerated $event): bool => $event->broadcastOn()->name === 'private-members.'.$this->member->id
            && $event->broadcastAs() === 'moderation.updated');
    });

    test('in Timeout, a Member still reads but can\'t post or react until it ends', function () {
        $message = postIn($this->channel, $this->moderator);
        $this->member->forceFill(['timeout_until' => now()->addHour()])->save();
        $this->actingAs($this->member->fresh());

        $this->get(route('channels.show', $this->channel))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canPost', false)->where('canReact', false));
        $this->post(route('channels.messages.store', $this->channel), ['body' => 'hi'])->assertForbidden();
        $this->postJson(route('channels.messages.reactions.store', [$this->channel, $message]), ['emoji' => '👍'])->assertForbidden();

        $this->travel(61)->minutes();

        $this->post(route('channels.messages.store', $this->channel), ['body' => 'back'])->assertRedirect();
        expect(Message::query()->where('body', 'back')->exists())->toBeTrue();
    });

    test('the end must lie in the future', function () {
        $this->actingAs($this->moderator)
            ->post(route('members.timeout', $this->member), ['until' => now()->subMinute()->toIso8601String()])
            ->assertSessionHasErrors('until');

        expect($this->member->fresh()->timeout_until)->toBeNull();
    });

    test('is refused without the Permission, against an equal, a superior, the Owner and oneself', function (string $who) {
        $actor = $who === 'plain' ? Member::factory()->create() : $this->moderator;
        $target = match ($who) {
            'plain' => $this->member,
            'owner' => owner(),
            'self' => $this->moderator,
            default => $this->{$who},
        };

        $this->actingAs($actor)
            ->post(route('members.timeout', $target), ['until' => now()->addHour()->toIso8601String()])
            ->assertForbidden();

        expect(ModerationLogEntry::query()->count())->toBe(0);
    })->with(['plain', 'peer', 'senior', 'owner', 'self']);
});

describe('Ban', function () {
    test('a Ban locks the account, revokes the Member\'s Invites and ends their sessions', function () {
        Event::fake([MemberModerated::class]);
        config(['session.driver' => 'database']);
        $this->member->forceFill(['remember_token' => 'old'])->save();
        $invite = Invite::factory()->for($this->member, 'creator')->create();
        $others = Invite::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'theirs', 'user_id' => $this->member->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'someone-elses', 'user_id' => $this->senior->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($this->moderator)
            ->post(route('members.ban', $this->member), ['reason' => 'harassment'])
            ->assertRedirect();

        $member = $this->member->fresh();
        expect($member->isBanned())->toBeTrue()
            ->and($member->remember_token)->not->toBe('old')
            ->and($invite->fresh()->revoked_at)->not->toBeNull()
            ->and($others->fresh()->revoked_at)->toBeNull()
            ->and(DB::table('sessions')->where('id', 'theirs')->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 'someone-elses')->exists())->toBeTrue();
        $entry = ModerationLogEntry::query()->sole();
        expect($entry->action)->toBe(ModerationAction::Ban)->and($entry->reason)->toBe('harassment');
        Event::assertDispatched(MemberModerated::class);
    });

    test('a Banned Member still logged in is logged out with their next request', function () {
        $this->member->forceFill(['banned_at' => now()])->save();

        $this->actingAs($this->member->fresh())->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    });

    test('a Banned Member\'s requests from scripts are refused', function () {
        $this->member->forceFill(['banned_at' => now()])->save();

        $this->actingAs($this->member->fresh())->postJson(route('channels.typing', $this->channel))->assertForbidden();
        $this->assertGuest();
    });

    test('a Banned Member can\'t log in, and only learns why with the right password', function () {
        $this->member->forceFill(['banned_at' => now(), 'password' => 'Correct-Horse-7'])->save();

        $this->post(route('login.store'), ['email' => $this->member->email, 'password' => 'Correct-Horse-7'])
            ->assertSessionHasErrors(['email' => __('moderation.banned')]);
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $this->member->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email')
            ->assertSessionDoesntHaveErrors(['email' => __('moderation.banned')]);
    });

    test('a Banned Member has no Permissions, not even into the Admin Panel', function () {
        $admin = memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create());
        $admin->forceFill(['banned_at' => now()])->save();

        expect($admin->fresh()->can('create', DirectConversation::class))->toBeFalse();
        $this->actingAs($admin->fresh())->get('/admin')->assertForbidden();
    });

    test('a Banned Member isn\'t offered for Direct Conversations', function () {
        $this->member->forceFill(['banned_at' => now()])->save();

        $usernames = array_column($this->actingAs($this->moderator)->getJson(route('members.search', ['q' => $this->member->username]))->json('members'), 'username');

        expect($usernames)->not->toContain($this->member->username);
    });

    test('is refused without the Permission, against an equal, a superior, the Owner and oneself', function (string $who) {
        $actor = $who === 'plain' ? Member::factory()->create() : $this->moderator;
        $target = match ($who) {
            'plain' => $this->member,
            'owner' => owner(),
            'self' => $this->moderator,
            default => $this->{$who},
        };

        $this->actingAs($actor)->post(route('members.ban', $target))->assertForbidden();

        expect($target->fresh()->isBanned())->toBeFalse()
            ->and(ModerationLogEntry::query()->count())->toBe(0);
    })->with(['plain', 'peer', 'senior', 'owner', 'self']);
});
