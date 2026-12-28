<?php

use App\Access\Permission;
use App\Events\MessageDeleted;
use App\Events\MessageEdited;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Event::fake([MessageEdited::class, MessageDeleted::class]);
    $this->author = Member::factory()->create();
    $this->channel = Channel::factory()->create();
    $this->message = Message::factory()->for($this->channel)->for($this->author, 'author')->create(['body' => 'Helo']);
});

describe('editing', function () {
    test('the author overwrites the body, which marks it edited, and gets the Message back', function () {
        Carbon::setTestNow('2026-12-27 13:00:00');

        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hello'])
            ->assertOk()
            ->assertJsonPath('message.id', $this->message->id)
            ->assertJsonPath('message.body', 'Hello')
            ->assertJsonPath('message.edited_at', '2026-12-27T13:00:00+00:00');

        expect($this->message->fresh())
            ->body->toBe('Hello')
            ->edited_at->not->toBeNull();
    });

    test('keeps no history: the old body is gone from the database', function () {
        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hello']);

        $this->assertDatabaseMissing('messages', ['body' => 'Helo']);
        expect(Message::query()->count())->toBe(1);
    });

    test('shows as edited in the history', function () {
        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hello']);

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('messages.data.0.body', 'Hello')
                ->whereNot('messages.data.0.edited_at', null));
    });

    test('an unchanged body is not marked edited', function () {
        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Helo'])
            ->assertOk();

        expect($this->message->fresh()->edited_at)->toBeNull();
    });

    test('is broadcast to the Channel', function () {
        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hello']);

        Event::assertDispatched(MessageEdited::class, function (MessageEdited $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastOn()->name === 'private-channels.'.$this->channel->id
                && $event->broadcastAs() === 'message.edited'
                && $payload['message']['body'] === 'Hello'
                && $payload['message']['edited_at'] !== null;
        });
    });

    test('nobody but the author can edit, not even the Owner', function () {
        foreach ([Member::factory()->create(), owner()] as $other) {
            $this->actingAs($other)
                ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hacked'])
                ->assertForbidden();
        }

        expect($this->message->fresh()->body)->toBe('Helo');
        Event::assertNotDispatched(MessageEdited::class);
    });

    test('needs the Permission to post in the Channel', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::PostMessages->value]]);

        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'Hello'])
            ->assertForbidden();
    });

    test('validates the body', function (string $body) {
        $this->actingAs($this->author)
            ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => $body])
            ->assertJsonValidationErrors('body');

        expect($this->message->fresh()->body)->toBe('Helo');
    })->with([
        'empty' => '',
        'too long' => str_repeat('a', 4001),
    ]);
});

describe('deleting', function () {
    test('the author erases the Message for good', function () {
        $this->actingAs($this->author)
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]))
            ->assertOk()
            ->assertJson(['id' => $this->message->id]);

        $this->assertDatabaseMissing('messages', ['id' => $this->message->id]);
        $this->assertDatabaseMissing('messages', ['body' => 'Helo']);
    });

    test('is broadcast with the id only', function () {
        $this->actingAs($this->author)
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]));

        Event::assertDispatched(MessageDeleted::class, fn (MessageDeleted $event): bool => $event->broadcastOn()->name === 'private-channels.'.$this->channel->id
            && $event->broadcastAs() === 'message.deleted'
            && $event->broadcastWith() === ['id' => $this->message->id]);
    });

    test('works even without the Permission to post any more', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::PostMessages->value]]);

        $this->actingAs($this->author)
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]))
            ->assertOk();
    });

    test('nobody but the author can delete', function () {
        $this->actingAs(Member::factory()->create())
            ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]))
            ->assertForbidden();

        $this->assertDatabaseHas('messages', ['id' => $this->message->id]);
        Event::assertNotDispatched(MessageDeleted::class);
    });
});

test('a Message is only found through its own Channel', function () {
    $other = Channel::factory()->create();

    $this->actingAs($this->author)
        ->patchJson(route('channels.messages.update', [$other, $this->message]), ['body' => 'x'])
        ->assertNotFound();
    $this->actingAs($this->author)
        ->deleteJson(route('channels.messages.destroy', [$other, $this->message]))
        ->assertNotFound();
});

test('in a Channel the author can no longer see, their Messages are not found', function () {
    ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);

    $this->actingAs($this->author)
        ->patchJson(route('channels.messages.update', [$this->channel, $this->message]), ['body' => 'x'])
        ->assertNotFound();
    $this->actingAs($this->author)
        ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->message]))
        ->assertNotFound();
});
