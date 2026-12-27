<?php

use App\Models\Channel;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

test('a Member can post a Message in a Channel and it appears in its history', function () {
    $channel = Channel::factory()->create();
    $member = Member::factory()->create(['username' => 'alice', 'display_name' => 'Alice']);

    $this->actingAs($member)
        ->post(route('channels.messages.store', $channel), ['body' => 'Hello **world**'])
        ->assertRedirect(route('channels.show', $channel))
        ->assertSessionHasNoErrors();

    $this->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 1)
            ->where('messages.data.0.body', 'Hello **world**')
            ->where('messages.data.0.author', ['id' => $member->id, 'username' => 'alice', 'display_name' => 'Alice', 'avatar' => null])
            ->where('messages.data.0.edited_at', null)
            ->has('messages.data.0.created_at'));
});

test('a Message body is stored as the raw text, HTML included', function () {
    $channel = Channel::factory()->create();
    $body = "<script>alert(1)</script>\n```php\necho 1;\n```";

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => $body]);

    $this->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page->where('messages.data.0.body', $body));
});

test('a Message appears only in the Channel it was posted in', function () {
    [$general, $random] = Channel::factory()->count(2)->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $general), ['body' => 'only here']);

    $this->get(route('channels.show', $random))
        ->assertInertia(fn (Assert $page) => $page->has('messages.data', 0));
});

test('a Message needs a body of at most 4000 characters', function (?string $body) {
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => $body])
        ->assertSessionHasErrors('body');

    expect($channel->messages()->count())->toBe(0);
})->with([
    'missing' => [null],
    'blank' => ['   '],
    'too long' => [str_repeat('a', 4001)],
]);

test('guests cannot post Messages or read a Channel', function () {
    $channel = Channel::factory()->create();

    $this->post(route('channels.messages.store', $channel), ['body' => 'hi'])->assertRedirect(route('login'));
    $this->get(route('channels.show', $channel))->assertRedirect(route('login'));

    expect($channel->messages()->count())->toBe(0);
});

test('posting in an unknown Channel is not found', function () {
    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', 999), ['body' => 'hi'])
        ->assertNotFound();
});
