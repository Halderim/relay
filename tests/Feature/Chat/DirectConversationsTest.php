<?php

use App\Access\Permission;
use App\Attachments\Attachments;
use App\Attachments\AttachmentStorage;
use App\Events\ConversationActivity;
use App\Events\DirectConversationJoined;
use App\Events\MemberMentioned;
use App\Events\MemberTyping;
use App\Events\MessagePosted;
use App\Events\ParticipantsChanged;
use App\Events\ReactionAdded;
use App\Members\AccountDeletion;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->ada = Member::factory()->create(['username' => 'ada', 'display_name' => 'Ada']);
    $this->bob = Member::factory()->create(['username' => 'bob', 'display_name' => 'Bob']);
    $this->eve = Member::factory()->create(['username' => 'eve', 'display_name' => 'Eve']);
});

function conversationOf(Member ...$members): DirectConversation
{
    return DirectConversation::factory()->between(...$members)->create();
}

function withoutEveryone(Permission $permission): void
{
    $everyone = Role::everyone();
    $everyone->permissions = array_values(array_diff($everyone->permissions, [$permission->value]));
    $everyone->save();
}

describe('starting', function () {
    test('a Member starts a Direct Conversation with another, who is told', function () {
        Event::fake([DirectConversationJoined::class]);

        $response = $this->actingAs($this->ada)->post(route('direct.store'), ['member_ids' => [$this->bob->id]]);

        $conversation = DirectConversation::query()->sole();
        $response->assertRedirect(route('direct.show', $conversation));
        expect($conversation->participants()->pluck('members.id')->sort()->values()->all())->toBe([$this->ada->id, $this->bob->id]);
        Event::assertDispatched(DirectConversationJoined::class, fn (DirectConversationJoined $event): bool => $event->memberIds === [$this->bob->id]
            && $event->broadcastOn()[0]->name === 'private-members.'.$this->bob->id
            && $event->broadcastAs() === 'direct.joined');
    });

    test('a Direct Conversation can\'t be started with Banned or unverified Members', function (string $state) {
        $unavailable = $state === 'banned'
            ? Member::factory()->create(['banned_at' => now(), 'display_name' => 'Mallory'])
            : Member::factory()->unverified()->create(['display_name' => 'Mallory']);

        $this->actingAs($this->ada)->post(route('direct.store'), ['member_ids' => [$this->bob->id, $unavailable->id]])
            ->assertSessionHasErrors(['member_ids' => __('chat.direct_member_unavailable', ['member' => 'Mallory'])]);

        expect(DirectConversation::query()->count())->toBe(0);
    })->with(['banned', 'unverified']);

    test('starting again with the same Member opens the existing conversation', function () {
        $existing = conversationOf($this->ada, $this->bob);

        $this->actingAs($this->bob)->post(route('direct.store'), ['member_ids' => [$this->ada->id]])
            ->assertRedirect(route('direct.show', $existing));

        expect(DirectConversation::query()->count())->toBe(1);
    });

    test('starting needs the Permission, which Everyone has by default', function () {
        expect($this->ada->can('create', DirectConversation::class))->toBeTrue();

        withoutEveryone(Permission::StartDirectConversations);

        $this->actingAs($this->ada->fresh())->post(route('direct.store'), ['member_ids' => [$this->bob->id]])->assertForbidden();
        expect(DirectConversation::query()->count())->toBe(0);
    });

    test('a group holds at most ten participants', function () {
        $nine = Member::factory()->count(9)->create()->pluck('id')->all();
        $this->actingAs($this->ada);

        $this->post(route('direct.store'), ['member_ids' => [...$nine, $this->bob->id]])->assertSessionHasErrors('member_ids');
        $this->post(route('direct.store'), ['member_ids' => $nine])->assertSessionHasNoErrors();

        expect(DirectConversation::query()->sole()->participants()->count())->toBe(10);
    });

    test('the other participants must be existing Members other than oneself', function () {
        $this->actingAs($this->ada);

        $this->post(route('direct.store'), ['member_ids' => [$this->ada->id]])->assertSessionHasErrors('member_ids.0');
        $this->post(route('direct.store'), ['member_ids' => [999]])->assertSessionHasErrors('member_ids.0');
        $this->post(route('direct.store'), ['member_ids' => []])->assertSessionHasErrors('member_ids');
    });
});

describe('adding and leaving', function () {
    test('any participant adds others; there is no owner', function () {
        Event::fake([DirectConversationJoined::class, ParticipantsChanged::class]);
        $conversation = conversationOf($this->ada, $this->bob);

        $this->actingAs($this->bob)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertRedirect(route('direct.show', $conversation));

        expect($conversation->participants()->count())->toBe(3);
        Event::assertDispatched(DirectConversationJoined::class, fn (DirectConversationJoined $event): bool => $event->memberIds === [$this->eve->id]);
        Event::assertDispatched(ParticipantsChanged::class, fn (ParticipantsChanged $event): bool => $event->broadcastOn()->name === 'private-direct.'.$conversation->id
            && count($event->broadcastWith()['participants']) === 3);
    });

    test('adding beyond ten is refused', function () {
        $conversation = conversationOf($this->ada, ...Member::factory()->count(8)->create()->all());
        $this->actingAs($this->ada);

        $this->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->bob->id, $this->eve->id]])
            ->assertSessionHasErrors('member_ids');
        $this->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->bob->id]])
            ->assertSessionHasNoErrors();

        expect($conversation->participants()->count())->toBe(10);
        $this->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertSessionHasErrors('member_ids');
    });

    test('adding someone already in it changes nothing', function () {
        $conversation = conversationOf($this->ada, $this->bob);

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->bob->id]])
            ->assertSessionHasNoErrors();

        expect($conversation->participants()->count())->toBe(2);
    });

    test('a participant who lost the Permission to start Direct Conversations can\'t add anyone', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        withoutEveryone(Permission::StartDirectConversations);

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertForbidden();

        expect($conversation->participants()->count())->toBe(2);
        // The conversation itself stays usable, and the page offers no adding.
        $this->get(route('direct.show', $conversation))->assertInertia(fn (Assert $page) => $page->where('canAddParticipants', false));
    });

    test('Banned and unverified Members can\'t be added, as Member search doesn\'t offer them', function (string $state) {
        $conversation = conversationOf($this->ada, $this->bob);
        $unavailable = $state === 'banned'
            ? Member::factory()->create(['banned_at' => now(), 'display_name' => 'Mallory'])
            : Member::factory()->unverified()->create(['display_name' => 'Mallory']);

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$unavailable->id]])
            ->assertSessionHasErrors(['member_ids' => __('chat.direct_member_unavailable', ['member' => 'Mallory'])]);

        expect($conversation->participants()->count())->toBe(2);
    })->with(['banned', 'unverified']);

    test('a Banned participant already in the conversation doesn\'t stop adding others', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $this->bob->forceFill(['banned_at' => now()])->save();

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->bob->id, $this->eve->id]])
            ->assertSessionHasNoErrors();

        expect($conversation->participants()->count())->toBe(3);
    });

    test('someone outside can\'t add anyone', function () {
        $conversation = conversationOf($this->ada, $this->bob);

        $this->actingAs($this->eve)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertNotFound();
    });

    test('a participant leaves and can no longer see the conversation', function () {
        Event::fake([ParticipantsChanged::class]);
        $conversation = conversationOf($this->ada, $this->bob, $this->eve);

        $this->actingAs($this->eve)->delete(route('direct.leave', $conversation))->assertRedirect(route('dashboard'));

        $this->get(route('direct.show', $conversation))->assertNotFound();
        expect($conversation->participants()->count())->toBe(2);
        Event::assertDispatched(ParticipantsChanged::class);
    });

    test('the last one out erases the conversation and its files', function () {
        Storage::fake(AttachmentStorage::LOCAL);
        $conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['files' => [UploadedFile::fake()->create('a.pdf', 1)]]);
        $path = Attachment::query()->sole()->path;

        $this->actingAs($this->ada)->delete(route('direct.leave', $conversation));
        expect(DirectConversation::query()->count())->toBe(1);

        $this->actingAs($this->bob)->delete(route('direct.leave', $conversation));
        expect(DirectConversation::query()->count())->toBe(0)
            ->and(Message::query()->count())->toBe(0);
        Storage::disk(AttachmentStorage::LOCAL)->assertMissing($path);
    });
});

describe('access', function () {
    beforeEach(function () {
        $this->conversation = conversationOf($this->ada, $this->bob);
        $this->message = Message::factory()->inDirect($this->conversation)->for($this->ada, 'author')->create(['body' => 'private']);
        $this->actingAs($this->eve);
    });

    test('to anyone else it doesn\'t exist', function (string $method, string $route, array $data) {
        $parameters = str_contains($route, 'messages.') && ! str_ends_with($route, 'messages.store')
            ? [$this->conversation, $this->message]
            : [$this->conversation];

        $this->json($method, route($route, $parameters), $data)->assertNotFound();
    })->with([
        'opening' => ['GET', 'direct.show', []],
        'posting' => ['POST', 'direct.messages.store', ['body' => 'hi']],
        'editing' => ['PATCH', 'direct.messages.update', ['body' => 'x']],
        'deleting' => ['DELETE', 'direct.messages.destroy', []],
        'reacting' => ['POST', 'direct.messages.reactions.store', ['emoji' => '👍']],
        'attachments' => ['GET', 'direct.messages.attachments.index', []],
        'typing' => ['POST', 'direct.typing', []],
        'reading' => ['POST', 'direct.read', ['message_id' => 1]],
        'leaving' => ['DELETE', 'direct.leave', []],
    ]);

    test('a Message of a Direct Conversation isn\'t reachable through a Channel', function () {
        $channel = Channel::factory()->create();
        $this->actingAs($this->ada);

        $this->patchJson(route('channels.messages.update', [$channel, $this->message]), ['body' => 'x'])->assertNotFound();
    });

    test('its Attachments are served only to participants', function () {
        Storage::fake(AttachmentStorage::LOCAL);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $this->conversation), ['files' => [UploadedFile::fake()->createWithContent('n.txt', 'secret')]]);
        $url = Attachments::url(Attachment::query()->sole());

        expect($this->actingAs($this->bob)->get($url)->assertOk()->streamedContent())->toBe('secret');
        $this->actingAs($this->eve)->get($url)->assertNotFound();
    });

    test('only participants may subscribe to its broadcast channel', function () {
        useReverb();
        $auth = fn (Member $member) => $this->actingAs($member)->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-direct.'.$this->conversation->id]);

        $auth($this->bob)->assertOk();
        $auth($this->eve)->assertForbidden();
        $this->actingAs($this->eve)->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-direct.999'])->assertForbidden();
    });
});

describe('Message features', function () {
    beforeEach(function () {
        $this->conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada);
    });

    test('posting broadcasts on its channel and tells the other participants with an excerpt', function () {
        Event::fake([MessagePosted::class, ConversationActivity::class]);

        $this->post(route('direct.messages.store', $this->conversation), ['body' => 'hello Bob'])
            ->assertRedirect(route('direct.show', $this->conversation));

        $message = Message::query()->sole();
        expect($message->channel_id)->toBeNull()->and($message->direct_conversation_id)->toBe($this->conversation->id);
        Event::assertDispatched(MessagePosted::class, fn (MessagePosted $event): bool => $event->broadcastOn()->name === 'private-direct.'.$this->conversation->id);
        Event::assertDispatched(ConversationActivity::class, fn (ConversationActivity $event): bool => array_map(fn ($c) => $c->name, $event->broadcastOn()) === ['private-members.'.$this->bob->id]
            && $event->broadcastWith() === ['type' => 'direct', 'id' => $this->conversation->id, 'message_id' => $message->id, 'author_id' => $this->ada->id, 'author' => 'Ada', 'excerpt' => 'hello Bob']);
    });

    test('Replies stay within the conversation', function () {
        $original = Message::factory()->inDirect($this->conversation)->create();
        $elsewhere = Message::factory()->create();

        $this->post(route('direct.messages.store', $this->conversation), ['body' => 're', 'reply_to_id' => $elsewhere->id])->assertSessionHasErrors('reply_to_id');
        $this->post(route('direct.messages.store', $this->conversation), ['body' => 're', 'reply_to_id' => $original->id])->assertSessionHasNoErrors();

        expect(Message::query()->latest('id')->first()->reply_to_id)->toBe($original->id);
    });

    test('editing, deleting and Reactions work', function () {
        Event::fake([ReactionAdded::class]);
        $message = Message::factory()->inDirect($this->conversation)->for($this->ada, 'author')->create(['body' => 'typo']);

        $this->patchJson(route('direct.messages.update', [$this->conversation, $message]), ['body' => 'fixed'])->assertOk();
        $this->actingAs($this->bob)->postJson(route('direct.messages.reactions.store', [$this->conversation, $message]), ['emoji' => '👍'])->assertOk();
        $this->actingAs($this->ada)->deleteJson(route('direct.messages.destroy', [$this->conversation, $message]))->assertOk();

        expect(Message::query()->count())->toBe(0);
        Event::assertDispatched(ReactionAdded::class, fn (ReactionAdded $event): bool => $event->broadcastOn()->name === 'private-direct.'.$this->conversation->id);
    });

    test('Mentions reach only participants, @everyone included', function () {
        Event::fake([MemberMentioned::class]);
        $this->actingAs(owner());
        $this->conversation->participants()->attach(owner()->id, ['joined_at' => now()]);

        $this->post(route('direct.messages.store', $this->conversation), ['body' => '@eve @everyone look']);

        Event::assertDispatched(MemberMentioned::class, function (MemberMentioned $event): bool {
            $ids = $event->memberIds;
            sort($ids);

            return $ids === [$this->ada->id, $this->bob->id]
                && $event->broadcastWith()['type'] === 'direct'
                && $event->broadcastWith()['name'] === null;
        });
    });

    test('Attachments follow the Instance-wide Attach Files Permission', function () {
        Storage::fake(AttachmentStorage::LOCAL);

        $this->post(route('direct.messages.store', $this->conversation), ['files' => [UploadedFile::fake()->create('a.pdf', 1)]])->assertSessionHasNoErrors();

        withoutEveryone(Permission::AttachFiles);
        $this->actingAs($this->ada->fresh())->post(route('direct.messages.store', $this->conversation), ['body' => 'x', 'files' => [UploadedFile::fake()->create('b.pdf', 1)]])->assertForbidden();
    });

    test('typing is told on its channel', function () {
        Event::fake([MemberTyping::class]);

        $this->postJson(route('direct.typing', $this->conversation))->assertNoContent();

        Event::assertDispatched(MemberTyping::class, fn (MemberTyping $event): bool => $event->broadcastOn()->name === 'private-direct.'.$this->conversation->id);
    });
});

describe('unread state', function () {
    /**
     * The sidebar's Direct Conversation unread counts, from a page that reads nothing.
     */
    function directUnreadFor(Member $member): array
    {
        $unread = [];
        test()->actingAs($member)->get(route('profile.edit'))
            ->assertInertia(function (Assert $page) use (&$unread) {
                $unread = $page->toArray()['props']['sidebar']['directUnread'];
            });

        return json_decode(json_encode($unread), true);
    }

    test('others\' Messages are unread until the conversation is opened', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'one @bob']);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'two']);

        expect(directUnreadFor($this->bob))->toBe([$conversation->id => ['unread' => 2, 'mentions' => 1]])
            ->and(directUnreadFor($this->ada))->toBe([]);

        $this->actingAs($this->bob)->get(route('direct.show', $conversation))->assertOk();

        expect(directUnreadFor($this->bob))->toBe([]);
    });

    test('someone added later doesn\'t inherit what came before', function () {
        Carbon::setTestNow('2026-12-27 10:00:00');
        $conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'before']);
        Carbon::setTestNow('2026-12-27 11:00:00');
        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]]);

        expect(directUnreadFor($this->eve))->toBe([]);

        Carbon::setTestNow('2026-12-27 12:00:00');
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'after']);
        expect(directUnreadFor($this->eve))->toBe([$conversation->id => ['unread' => 1, 'mentions' => 0]]);
    });

    test('reading a Message that arrived live moves the marker', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $message = Message::factory()->inDirect($conversation)->for($this->ada, 'author')->create();

        $this->actingAs($this->bob)->postJson(route('direct.read', $conversation), ['message_id' => $message->id])->assertNoContent();

        expect(directUnreadFor($this->bob))->toBe([]);
    });
});

describe('pages', function () {
    test('the conversation page names it after the others and lists its participants', function () {
        $conversation = conversationOf($this->ada, $this->bob, $this->eve);

        $this->actingAs($this->ada)->get(route('direct.show', $conversation))
            ->assertInertia(fn (Assert $page) => $page
                ->component('direct/Show')
                ->where('direct.title', 'Bob, Eve')
                ->where('conversation', ['type' => 'direct', 'id' => $conversation->id])
                ->where('canPost', true)
                ->where('canAddParticipants', true)
                ->has('members', 3));
    });

    test('the sidebar lists one\'s conversations, newest activity first', function () {
        $older = conversationOf($this->ada, $this->bob);
        $newer = conversationOf($this->ada, $this->eve);
        conversationOf($this->bob, $this->eve);
        $older->forceFill(['last_message_at' => now()->subDay()])->save();
        $newer->forceFill(['last_message_at' => now()])->save();

        $this->actingAs($this->ada)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sidebar.directConversations.0.id', $newer->id)
                ->where('sidebar.directConversations.0.title', 'Eve')
                ->where('sidebar.directConversations.1.id', $older->id)
                ->has('sidebar.directConversations', 2)
                ->where('sidebar.canStartDirect', true));
    });

    test('Members can be found by name to start a conversation, oneself excluded', function () {
        $usernames = fn (string $q): array => array_column($this->actingAs($this->ada)->getJson(route('members.search', ['q' => $q]))->assertOk()->json('members'), 'username');

        expect($usernames('bo'))->toContain('bob')->not->toContain('eve')
            ->and($usernames('ada'))->not->toContain('ada');
    });
});

describe('archive', function () {
    test('when the second-last participant leaves, the last one can read but not post, edit, react or add', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'before']);
        $message = Message::query()->sole();

        $this->actingAs($this->bob)->delete(route('direct.leave', $conversation));

        $this->actingAs($this->ada)->get(route('direct.show', $conversation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('archived', true)
                ->where('canPost', false)
                ->where('canReact', false)
                ->where('canAttach', false)
                ->where('canAddParticipants', false)
                ->has('messages.data', 1));

        $this->post(route('direct.messages.store', $conversation), ['body' => 'anyone?'])->assertForbidden();
        $this->patch(route('direct.messages.update', [$conversation, $message]), ['body' => 'changed'])->assertForbidden();
        $this->post(route('direct.messages.reactions.store', [$conversation, $message]), ['emoji' => '👍'])->assertForbidden();
        $this->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])->assertForbidden();

        expect($message->fresh()->body)->toBe('before')
            ->and($conversation->participants()->count())->toBe(1);
    });

    test('the last participant can still delete their own Messages and leave, which erases it', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'mine']);
        $message = Message::query()->sole();
        $this->actingAs($this->bob)->delete(route('direct.leave', $conversation));

        $this->actingAs($this->ada)->delete(route('direct.messages.destroy', [$conversation, $message]))->assertSuccessful();
        $this->delete(route('direct.leave', $conversation))->assertRedirect(route('dashboard'));

        expect(DirectConversation::query()->count())->toBe(0);
    });

    test('deleting the second-last participant\'s account archives it too', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        $this->bob->forceFill(['password' => 'Correct-Horse-7'])->save();

        $this->actingAs($this->bob)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-7']);

        expect($conversation->fresh()->isArchived())->toBeTrue();
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'hello?'])->assertForbidden();
    });

    test('a group that shrinks to two stays open', function () {
        $conversation = conversationOf($this->ada, $this->bob, $this->eve);

        $this->actingAs($this->eve)->delete(route('direct.leave', $conversation));

        expect($conversation->fresh()->isArchived())->toBeFalse();
        $this->actingAs($this->ada)->post(route('direct.messages.store', $conversation), ['body' => 'still here'])->assertRedirect();
    });

    test('starting a conversation with the Member who left makes a new one instead of reviving the archive', function () {
        $archive = conversationOf($this->ada, $this->bob);
        $this->actingAs($this->bob)->delete(route('direct.leave', $archive));

        $this->actingAs($this->ada)->post(route('direct.store'), ['member_ids' => [$this->bob->id]]);

        expect(DirectConversation::query()->count())->toBe(2)
            ->and($archive->fresh()->isArchived())->toBeTrue();
    });
});

describe('races', function () {
    test('if everyone else leaves right after the policy check, adding is refused under the lock', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        // The other participant leaves between the policy check and the locked block.
        Gate::after(function ($user, string $ability) use ($conversation): void {
            if ($ability === 'addParticipants') {
                $conversation->participants()->detach($this->bob->id);
            }
        });

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertSessionHasErrors(['member_ids' => __('chat.direct_archived_add')]);

        expect($conversation->participants()->pluck('members.id')->all())->toBe([$this->ada->id]);
    });

    test('if the conversation is erased right after the policy check, adding finds nothing', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        Gate::after(function ($user, string $ability) use ($conversation): void {
            if ($ability === 'addParticipants') {
                DirectConversation::query()->whereKey($conversation->id)->delete();
            }
        });

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertNotFound();

        expect(DirectConversation::query()->count())->toBe(0);
    });

    test('if the Member adding leaves right after the policy check, adding is refused under the lock', function () {
        $conversation = conversationOf($this->ada, $this->bob, $this->eve);
        // Ada leaves in another tab between the policy check and the locked block.
        Gate::after(function ($user, string $ability) use ($conversation): void {
            if ($ability === 'addParticipants') {
                $conversation->participants()->detach($this->ada->id);
            }
        });
        $newcomer = Member::factory()->create();

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$newcomer->id]])
            ->assertForbidden();

        expect($conversation->participants()->pluck('members.id')->sort()->values()->all())->toBe([$this->bob->id, $this->eve->id]);
    });

    test('if the other participant deletes their account right after the policy check, adding can\'t revive the archive', function () {
        $conversation = conversationOf($this->ada, $this->bob);
        Gate::after(function ($user, string $ability): void {
            if ($ability === 'addParticipants') {
                app(AccountDeletion::class)->delete($this->bob);
            }
        });

        $this->actingAs($this->ada)->post(route('direct.participants.store', $conversation), ['member_ids' => [$this->eve->id]])
            ->assertSessionHasErrors(['member_ids' => __('chat.direct_archived_add')]);

        expect($conversation->participants()->pluck('members.id')->all())->toBe([$this->ada->id]);
    });

    test('account deletion locks the Member\'s Direct Conversations in id order before leaving them', function () {
        $second = conversationOf($this->bob, $this->eve);
        $first = conversationOf($this->bob, $this->ada);
        $locked = [];
        // SQLite has no row locks, so the query builder is watched instead.
        DirectConversation::addGlobalScope('watch-locks', function ($query) use (&$locked): void {
            if ($query->getQuery()->lock === true) {
                $locked[] = $query->getQuery()->orders;
            }
        });

        app(AccountDeletion::class)->delete($this->bob);
        Model::clearBootedModels();

        expect($locked)->toBe([[['column' => 'id', 'direction' => 'asc']]])
            ->and($first->id)->toBeGreaterThan($second->id);
    });
});

describe('account deletion', function () {
    test('tells the conversations the Member leaves behind, which turn read-only with one left', function () {
        $pair = conversationOf($this->ada, $this->bob);
        $group = conversationOf($this->ada, $this->bob, $this->eve);
        $this->bob->forceFill(['password' => 'Correct-Horse-7'])->save();
        Event::fake([ParticipantsChanged::class]);

        $this->actingAs($this->bob)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-7']);

        $told = [];
        Event::assertDispatched(ParticipantsChanged::class, function (ParticipantsChanged $event) use (&$told): bool {
            $told[] = $event->conversation->id;

            return true;
        });
        sort($told);
        expect($told)->toBe([$pair->id, $group->id])
            ->and($pair->fresh()->isArchived())->toBeTrue();
    });
});
