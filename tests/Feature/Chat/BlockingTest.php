<?php

use App\Events\ConversationActivity;
use App\Events\MemberMentioned;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->ada = Member::factory()->create(['username' => 'ada', 'display_name' => 'Ada']);
    $this->bob = Member::factory()->create(['username' => 'bob', 'display_name' => 'Bob']);
    $this->eve = Member::factory()->create(['username' => 'eve', 'display_name' => 'Eve']);
});

test('a Member Blocks and unblocks another', function () {
    $this->actingAs($this->ada)->post(route('members.block', $this->bob))->assertRedirect();
    expect($this->ada->hasBlocked($this->bob))->toBeTrue()
        ->and($this->bob->hasBlocked($this->ada))->toBeFalse();

    // Blocking twice changes nothing.
    $this->post(route('members.block', $this->bob))->assertRedirect();
    expect($this->ada->blocking()->count())->toBe(1);

    $this->delete(route('members.unblock', $this->bob))->assertRedirect();
    expect($this->ada->hasBlocked($this->bob))->toBeFalse();
});

test('nobody Blocks themselves', function () {
    $this->actingAs($this->ada)->post(route('members.block', $this->ada))->assertStatus(422);

    expect($this->ada->blocking()->count())->toBe(0);
});

test('anyone may Block anyone, whatever their rank', function () {
    $this->actingAs($this->ada)->post(route('members.block', owner()))->assertRedirect();

    expect($this->ada->hasBlocked(owner()))->toBeTrue();
});

test('the client learns whom the reader Blocked, to hide their Messages', function () {
    $this->ada->blocking()->attach($this->bob->id, ['created_at' => now()]);

    $this->actingAs($this->ada)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebar.blockedIds', [$this->bob->id]));
    $this->actingAs($this->bob)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebar.blockedIds', []));
});

test('the settings page lists the Members one Blocked', function () {
    $this->ada->blocking()->attach([$this->bob->id => ['created_at' => now()], $this->eve->id => ['created_at' => now()]]);

    $this->actingAs($this->ada)->get(route('blocked.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Blocked')
            ->where('blocked.0.username', 'bob')
            ->where('blocked.1.username', 'eve'));
});

describe('Direct Conversations', function () {
    beforeEach(fn () => $this->ada->blocking()->attach($this->bob->id, ['created_at' => now()]));

    test('a blocked Member can\'t start one with the Member who Blocked them', function () {
        $this->actingAs($this->bob)->post(route('direct.store'), ['member_ids' => [$this->ada->id]])
            ->assertSessionHasErrors(['member_ids' => __('blocking.refused', ['member' => 'Ada'])]);

        expect(DirectConversation::query()->count())->toBe(0);
    });

    test('nor a group that includes them', function () {
        $this->actingAs($this->bob)->post(route('direct.store'), ['member_ids' => [$this->eve->id, $this->ada->id]])
            ->assertSessionHasErrors('member_ids');

        expect(DirectConversation::query()->count())->toBe(0);
    });

    test('nor reopen their earlier conversation of the two by starting it again', function () {
        DirectConversation::factory()->between($this->ada, $this->bob)->create();

        $this->actingAs($this->bob)->post(route('direct.store'), ['member_ids' => [$this->ada->id]])
            ->assertSessionHasErrors('member_ids');
    });

    test('nor add them to another conversation', function () {
        $conversation = DirectConversation::factory()->between($this->bob, $this->eve)->create();

        $this->actingAs($this->bob)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->ada->id]])
            ->assertSessionHasErrors('member_ids');

        expect($conversation->hasParticipant($this->ada))->toBeFalse();
    });

    test('the Block is one-way: the blocker may still start one', function () {
        $this->actingAs($this->ada)->post(route('direct.store'), ['member_ids' => [$this->bob->id]])
            ->assertSessionHasNoErrors();

        expect(DirectConversation::query()->count())->toBe(1);
    });

    test('unblocking allows it again', function () {
        $this->actingAs($this->ada)->delete(route('members.unblock', $this->bob));

        $this->actingAs($this->bob)->post(route('direct.store'), ['member_ids' => [$this->ada->id]])
            ->assertSessionHasNoErrors();

        expect(DirectConversation::query()->count())->toBe(1);
    });
});

describe('notifications', function () {
    beforeEach(fn () => $this->ada->blocking()->attach($this->bob->id, ['created_at' => now()]));

    test('Mentions by a blocked Member notify nobody who Blocked them', function () {
        Event::fake([MemberMentioned::class]);
        $channel = Channel::factory()->create();

        $this->actingAs($this->bob)->post(route('channels.messages.store', $channel), ['body' => '@ada @eve hello']);

        Event::assertDispatched(MemberMentioned::class, fn (MemberMentioned $event): bool => $event->memberIds === [$this->eve->id]);
    });

    test('Direct Messages tell the client who wrote them, so it can keep quiet about blocked Members', function () {
        Event::fake([ConversationActivity::class]);
        $conversation = DirectConversation::factory()->between($this->ada, $this->bob)->create();

        $this->actingAs($this->bob)->post(route('direct.messages.store', $conversation), ['body' => 'still here']);

        Event::assertDispatched(ConversationActivity::class, fn (ConversationActivity $event): bool => $event->broadcastWith()['author_id'] === $this->bob->id);
    });
});

test('a Block goes with either account', function () {
    $this->ada->blocking()->attach($this->bob->id, ['created_at' => now()]);

    $this->bob->delete();

    expect($this->ada->blocking()->count())->toBe(0);
});
