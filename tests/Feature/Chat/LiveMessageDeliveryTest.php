<?php

use App\Events\MessagePosted;
use App\Models\Channel;
use App\Models\Member;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Broadcast through a Reverb connection with known credentials, as the stack does.
 */
function useReverb(array $options = []): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
        'broadcasting.connections.reverb.options' => [
            'host' => '127.0.0.1',
            'port' => 1,
            'scheme' => 'http',
            'useTLS' => false,
            ...$options,
        ],
    ]);

    // The channel rules were registered on the broadcaster of the boot-time config.
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');
}

test('posting a Message broadcasts it on that Channel\'s private broadcast channel', function () {
    Event::fake([MessagePosted::class]);
    $channel = Channel::factory()->create();
    $member = Member::factory()->create(['username' => 'alice', 'display_name' => 'Alice']);

    $this->actingAs($member)
        ->post(route('channels.messages.store', $channel), ['body' => 'Hello _live_']);

    Event::assertDispatchedTimes(MessagePosted::class, 1);
    Event::assertDispatched(MessagePosted::class, function (MessagePosted $event) use ($channel, $member) {
        $payload = $event->broadcastWith();

        return $event->broadcastOn()->name === "private-channels.{$channel->id}"
            && $event->broadcastAs() === 'message.posted'
            && $payload['message']['id'] === $channel->messages()->sole()->id
            && $payload['message']['body'] === 'Hello _live_'
            && $payload['message']['author'] === ['id' => $member->id, 'username' => 'alice', 'display_name' => 'Alice']
            && $payload['message']['edited_at'] === null;
    });
});

test('the broadcast Message has the same shape as the Message in the Channel\'s history', function () {
    Event::fake([MessagePosted::class]);
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => 'same everywhere']);

    $broadcast = null;
    Event::assertDispatched(MessagePosted::class, function (MessagePosted $event) use (&$broadcast) {
        $broadcast = $event->broadcastWith()['message'];

        return true;
    });

    $this->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page->where('messages.data.0', $broadcast));
});

test('a refused post broadcasts nothing', function () {
    Event::fake([MessagePosted::class]);
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => '']);

    Event::assertNotDispatched(MessagePosted::class);
});

test('a Message is still posted when Reverb cannot be reached', function () {
    useReverb();
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => 'nobody is listening'])
        ->assertRedirect(route('channels.show', $channel))
        ->assertSessionHasNoErrors();

    expect($channel->messages()->sole()->body)->toBe('nobody is listening');
});

test('a Member may subscribe to a Channel\'s broadcast channel', function () {
    useReverb();
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-channels.{$channel->id}",
        ])
        ->assertOk()
        ->assertJsonStructure(['auth'])
        ->assertJsonPath('auth', fn (string $auth) => str_starts_with($auth, 'test-key:'));
});

test('a guest may not subscribe to a Channel\'s broadcast channel', function () {
    useReverb();
    $channel = Channel::factory()->create();

    $this->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-channels.{$channel->id}",
    ])->assertForbidden();
});

test('nobody may subscribe to the broadcast channel of a Channel that does not exist', function () {
    useReverb();

    $this->actingAs(Member::factory()->create())
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-channels.999',
        ])
        ->assertForbidden();
});

test('logged-in Members get the Reverb app key at runtime and guests do not', function () {
    useReverb();

    $this->actingAs(Member::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('reverb', ['key' => 'test-key']));

    auth()->logout();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('reverb', null));
});
