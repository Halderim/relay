<?php

use App\Access\Permission;
use App\Emoji\CustomEmojis;
use App\Events\CustomEmojiDeleted;
use App\Events\ReactionAdded;
use App\Events\ReactionRemoved;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\CustomEmoji;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Models\Reaction;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Event::fake([ReactionAdded::class, ReactionRemoved::class]);
    $this->channel = Channel::factory()->create();
    $this->message = Message::factory()->for($this->channel)->create();
    $this->member = Member::factory()->create();
});

function react(Message $message, string $emoji): TestResponse
{
    return test()->postJson(route('channels.messages.reactions.store', [$message->channel_id, $message]), ['emoji' => $emoji]);
}

function unreact(Message $message, string $emoji): TestResponse
{
    return test()->deleteJson(route('channels.messages.reactions.destroy', [$message->channel_id, $message]), ['emoji' => $emoji]);
}

test('a Member adds a Reaction and gets the grouped Reactions back', function () {
    $this->actingAs($this->member);

    react($this->message, '👍')
        ->assertOk()
        ->assertExactJson([
            'message_id' => $this->message->id,
            'reactions' => [['emoji' => '👍', 'member_ids' => [$this->member->id]]],
        ]);

    expect(Reaction::query()->sole())
        ->member_id->toBe($this->member->id)
        ->emoji->toBe('👍');
});

test('Reactions are grouped by emoji with counts, in the order each emoji was first used', function () {
    $others = Member::factory()->count(2)->create();
    Reaction::factory()->for($this->message)->for($others[0])->create(['emoji' => '🎉']);
    Reaction::factory()->for($this->message)->for($others[1])->create(['emoji' => '👍']);
    Reaction::factory()->for($this->message)->for($others[1])->create(['emoji' => '🎉']);

    $this->actingAs($this->member)
        ->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page->where('messages.data.0.reactions', [
            ['emoji' => '🎉', 'member_ids' => [$others[0]->id, $others[1]->id]],
            ['emoji' => '👍', 'member_ids' => [$others[1]->id]],
        ]));
});

test('reacting twice with the same emoji counts once and broadcasts once', function () {
    $this->actingAs($this->member);

    react($this->message, '👍');
    react($this->message, '👍')->assertOk();

    expect(Reaction::query()->count())->toBe(1);
    Event::assertDispatchedTimes(ReactionAdded::class, 1);
});

test('adding a Reaction is broadcast to the Channel', function () {
    $this->actingAs($this->member);

    react($this->message, '❤️');

    Event::assertDispatched(ReactionAdded::class, fn (ReactionAdded $event): bool => $event->broadcastOn()->name === 'private-channels.'.$this->channel->id
        && $event->broadcastAs() === 'reaction.added'
        && $event->broadcastWith() === ['message_id' => $this->message->id, 'member_id' => $this->member->id, 'emoji' => '❤️']);
});

test('a Member removes their own Reaction, which is broadcast', function () {
    Reaction::factory()->for($this->message)->for($this->member)->create(['emoji' => '👍']);
    $other = Reaction::factory()->for($this->message)->create(['emoji' => '👍']);

    $this->actingAs($this->member);
    unreact($this->message, '👍')
        ->assertOk()
        ->assertJsonPath('reactions', [['emoji' => '👍', 'member_ids' => [$other->member_id]]]);

    expect(Reaction::query()->pluck('id')->all())->toBe([$other->id]);
    Event::assertDispatched(ReactionRemoved::class, fn (ReactionRemoved $event): bool => $event->broadcastAs() === 'reaction.removed'
        && $event->broadcastWith() === ['message_id' => $this->message->id, 'member_id' => $this->member->id, 'emoji' => '👍']);
});

test('removing a Reaction the Member did not add changes and broadcasts nothing', function () {
    Reaction::factory()->for($this->message)->create(['emoji' => '👍']);

    $this->actingAs($this->member);
    unreact($this->message, '👍')->assertOk();

    expect(Reaction::query()->count())->toBe(1);
    Event::assertNotDispatched(ReactionRemoved::class);
});

test('adding needs the add Reactions Permission, removing one\'s own does not', function () {
    Reaction::factory()->for($this->message)->for($this->member)->create(['emoji' => '👍']);
    ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::AddReactions->value]]);

    $this->actingAs($this->member);
    $this->get(route('channels.show', $this->channel))->assertInertia(fn (Assert $page) => $page->where('canReact', false));
    react($this->message, '🎉')->assertForbidden();
    unreact($this->message, '👍')->assertOk();

    expect(Reaction::query()->count())->toBe(0);
});

test('only single Unicode emoji are accepted', function (string $emoji, bool $valid) {
    $this->actingAs($this->member);

    $response = react($this->message, $emoji);

    $valid ? $response->assertOk() : $response->assertJsonValidationErrors('emoji');
})->with([
    'thumbs up' => ['👍', true],
    'with skin tone' => ['👍🏽', true],
    'with variation selector' => ['❤️', true],
    'ZWJ sequence' => ['👨‍👩‍👧', true],
    'flag' => ['🇩🇪', true],
    'keycap' => ['1️⃣', true],
    'text' => ['lol', false],
    'emoji with text' => ['👍 yes', false],
    'two emoji' => ['👍👍', false],
    'markup' => ['<b>', false],
    'empty' => ['', false],
]);

describe('Custom Emojis', function () {
    beforeEach(function () {
        Event::fake([CustomEmojiDeleted::class, ReactionAdded::class, ReactionRemoved::class]);
        $this->wave = (new CustomEmoji)->forceFill(['name' => 'wave', 'disk' => 'attachments', 'path' => 'emojis/a.webp', 'mime' => 'image/webp', 'width' => 32, 'height' => 32]);
        $this->wave->save();
    });

    test('a Member reacts with one and takes it back', function () {
        $this->actingAs($this->member);

        react($this->message, ':wave:')->assertOk()->assertJsonPath('reactions', [['emoji' => ':wave:', 'member_ids' => [$this->member->id]]]);
        react($this->message, ':wave:')->assertOk();
        expect(Reaction::query()->count())->toBe(1);
        Event::assertDispatchedTimes(ReactionAdded::class, 1);

        unreact($this->message, ':wave:')->assertOk()->assertJsonPath('reactions', []);
        Event::assertDispatched(ReactionRemoved::class, fn (ReactionRemoved $event): bool => $event->emoji === ':wave:');
    });

    test('also in a Direct Conversation', function () {
        $direct = DirectConversation::factory()->between($this->member, Member::factory()->create())->create();
        $message = Message::factory()->create(['channel_id' => null, 'direct_conversation_id' => $direct->id]);

        $this->actingAs($this->member)
            ->postJson(route('direct.messages.reactions.store', [$direct, $message]), ['emoji' => ':wave:'])
            ->assertOk();
    });

    test('names that don\'t exist are refused', function (string $emoji) {
        $this->actingAs($this->member);

        react($this->message, $emoji)->assertJsonValidationErrors('emoji');
        expect(Reaction::query()->count())->toBe(0);
    })->with([':nope:', ':WAVE:', 'wave', ':wave', ':wave::wave:', ':wave: ok', ":wave:\n:"]);

    test('they count towards the limit and need the Permission', function () {
        app(Settings::class)->set(Setting::ReactionMaxEmoji, 1);
        $this->actingAs($this->member);

        react($this->message, '👍')->assertOk();
        react($this->message, ':wave:')->assertJsonValidationErrors(['emoji' => __('chat.too_many_reactions')]);

        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::AddReactions->value]]);
        react($this->message, ':wave:')->assertForbidden();
    });

    test('deleting one deletes its Reactions and no others', function () {
        Reaction::factory()->for($this->message)->count(2)->create(['emoji' => ':wave:']);
        $other = Reaction::factory()->for($this->message)->create(['emoji' => '👋']);
        expect($this->wave->reactions()->count())->toBe(2);

        app(CustomEmojis::class)->delete($this->wave);

        expect(Reaction::query()->pluck('id')->all())->toBe([$other->id]);
        $this->actingAs($this->member);
        react($this->message, ':wave:')->assertJsonValidationErrors(['emoji' => __('chat.no_such_custom_emoji')]);
    });
});

test('by default a Message takes at most 20 different emoji, but more Members on existing ones', function () {
    $emoji = ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '🙃', '😉', '😊', '😇', '🥰', '😍', '🤩', '😘', '😗', '😚', '😙'];
    foreach ($emoji as $one) {
        Reaction::factory()->for($this->message)->create(['emoji' => $one]);
    }

    $this->actingAs($this->member);
    react($this->message, '👍')->assertJsonValidationErrors('emoji');
    react($this->message, '😀')->assertOk();
});

test('the number of different emoji follows the Setting', function () {
    app(Settings::class)->set(Setting::ReactionMaxEmoji, 2);
    $this->actingAs($this->member);

    react($this->message, '😀')->assertOk();
    react($this->message, '😃')->assertOk();
    react($this->message, '😄')->assertJsonValidationErrors(['emoji' => __('chat.too_many_reactions')]);

    app(Settings::class)->set(Setting::ReactionMaxEmoji, 3);
    react($this->message, '😄')->assertOk();
});

test('Reactions on a Message of a Channel the Member cannot see are not found', function () {
    ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);

    $this->actingAs($this->member);
    react($this->message, '👍')->assertNotFound();
    unreact($this->message, '👍')->assertNotFound();
});

test('deleting a Message deletes its Reactions', function () {
    Reaction::factory()->for($this->message)->count(2)->create();

    $this->actingAs($this->message->author)
        ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]));

    expect(Reaction::query()->count())->toBe(0);
});

test('reacting has a fixed rate limit', function () {
    $this->actingAs($this->member);

    foreach (range(1, 60) as $ignored) {
        react($this->message, '👍');
    }

    react($this->message, '👍')->assertTooManyRequests();
});
