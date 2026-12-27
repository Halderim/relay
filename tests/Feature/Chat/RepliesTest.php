<?php

use App\Events\MessagePosted;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->channel = Channel::factory()->create();
    $this->original = Message::factory()->for($this->channel)->create(['body' => 'What time is the meeting?']);
});

test('a Reply references the earlier Message and shows an excerpt of it', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->post(route('channels.messages.store', $this->channel), ['body' => 'At three', 'reply_to_id' => $this->original->id])
        ->assertSessionHasNoErrors();

    $reply = Message::query()->where('body', 'At three')->sole();
    expect($reply->reply_to_id)->toBe($this->original->id)
        ->and($reply->is_reply)->toBeTrue();

    $this->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.data.0.body', 'At three')
            ->where('messages.data.0.is_reply', true)
            ->where('messages.data.0.reply_to.id', $this->original->id)
            ->where('messages.data.0.reply_to.excerpt', 'What time is the meeting?')
            ->where('messages.data.0.reply_to.author.id', $this->original->member_id)
            ->where('messages.data.1.reply_to', null));
});

test('the excerpt is shortened', function () {
    $this->original->update(['body' => str_repeat('a', 250)]);

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $this->channel), ['body' => 'Hm', 'reply_to_id' => $this->original->id]);

    $this->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page->where('messages.data.0.reply_to.excerpt', str_repeat('a', 200).'...'));
});

test('can only answer a Message of the same Channel', function () {
    $elsewhere = Message::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $this->channel), ['body' => 'Hm', 'reply_to_id' => $elsewhere->id])
        ->assertSessionHasErrors('reply_to_id');

    $this->assertDatabaseMissing('messages', ['body' => 'Hm']);
});

test('when the original is deleted, the Reply stays and shows that it answered a deleted Message', function () {
    $reply = Message::factory()->for($this->channel)->create(['body' => 'At three']);
    $reply->replyingTo($this->original)->save();

    $this->actingAs($this->original->author)
        ->deleteJson(route('channels.messages.destroy', [$this->channel, $this->original]))
        ->assertOk();

    $this->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 1)
            ->where('messages.data.0.is_reply', true)
            ->where('messages.data.0.reply_to', null));
});

test('the live broadcast of a Reply carries the reference', function () {
    Event::fake([MessagePosted::class]);

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $this->channel), ['body' => 'At three', 'reply_to_id' => $this->original->id]);

    Event::assertDispatched(MessagePosted::class, fn ($event): bool => $event->broadcastWith()['message']['reply_to']['id'] === $this->original->id);
});
