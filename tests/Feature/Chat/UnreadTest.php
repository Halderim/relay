<?php

use App\Access\Permission;
use App\Events\ChannelActivity;
use App\Events\ReadMarkerMoved;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Message;
use App\Models\ReadMarker;
use App\Models\Role;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Carbon::setTestNow('2026-12-27 10:00:00');
    $this->reader = Member::factory()->create(['username' => 'reader']);
    $this->writer = Member::factory()->create();
    $this->general = Channel::factory()->create(['name' => 'general']);
    $this->random = Channel::factory()->create(['name' => 'random']);
    Carbon::setTestNow('2026-12-27 11:00:00');
});

function write(Member $author, Channel $channel, string $body = 'hi'): Message
{
    return Message::factory()->for($channel)->for($author, 'author')->create(['body' => $body]);
}

/**
 * The sidebar's unread counts for the Member, from a page that doesn't read any Channel.
 */
function unreadFor(Member $member): array
{
    $unread = [];
    test()->actingAs($member)->get(route('profile.edit'))
        ->assertInertia(function (Assert $page) use (&$unread) {
            $unread = $page->toArray()['props']['sidebar']['unread'];
        });

    return json_decode(json_encode($unread), true);
}

test('Messages by others after the Member joined are unread', function () {
    write($this->writer, $this->general);
    write($this->writer, $this->general);
    write($this->writer, $this->random);
    write($this->reader, $this->random);

    expect(unreadFor($this->reader))->toBe([
        $this->general->id => ['unread' => 2, 'mentions' => 0],
        $this->random->id => ['unread' => 1, 'mentions' => 0],
    ]);
});

test('Messages from before the Member joined are not unread', function () {
    Carbon::setTestNow('2026-12-27 09:00:00');
    write($this->writer, $this->general);
    Carbon::setTestNow('2026-12-27 11:00:00');

    expect(unreadFor($this->reader))->toBe([]);
});

test('opening a Channel reads it and shows where the Member had read up to', function () {
    $first = write($this->writer, $this->general);
    ReadMarker::query()->forceCreate(['member_id' => $this->reader->id, 'channel_id' => $this->general->id, 'last_read_message_id' => $first->id]);
    $second = write($this->writer, $this->general);

    $this->actingAs($this->reader)
        ->get(route('channels.show', $this->general))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lastReadId', $first->id)
            ->missing("sidebar.unread.{$this->general->id}"));

    expect(ReadMarker::query()->where('member_id', $this->reader->id)->sole()->last_read_message_id)->toBe($second->id)
        ->and(unreadFor($this->reader))->toBe([]);
});

test('posting reads the Channel', function () {
    write($this->writer, $this->general);

    $this->actingAs($this->reader)->post(route('channels.messages.store', $this->general), ['body' => 'me too']);

    expect(unreadFor($this->reader))->toBe([]);
});

test('reading up to a Message that arrived live moves the marker forward, never back', function () {
    $first = write($this->writer, $this->general);
    $second = write($this->writer, $this->general);
    $this->actingAs($this->reader);

    $this->postJson(route('channels.read', $this->general), ['message_id' => $first->id])->assertNoContent();
    expect(unreadFor($this->reader)[$this->general->id]['unread'])->toBe(1);

    $this->postJson(route('channels.read', $this->general), ['message_id' => $second->id])->assertNoContent();
    $this->postJson(route('channels.read', $this->general), ['message_id' => $first->id])->assertNoContent();

    expect(ReadMarker::query()->sole()->last_read_message_id)->toBe($second->id)
        ->and(unreadFor($this->reader))->toBe([]);
});

test('reading tells the Member\'s other tabs', function () {
    Event::fake([ReadMarkerMoved::class]);
    $message = write($this->writer, $this->general);

    $this->actingAs($this->reader)->postJson(route('channels.read', $this->general), ['message_id' => $message->id]);
    $this->actingAs($this->reader)->postJson(route('channels.read', $this->general), ['message_id' => $message->id]);

    Event::assertDispatchedTimes(ReadMarkerMoved::class, 1);
    Event::assertDispatched(ReadMarkerMoved::class, fn (ReadMarkerMoved $event): bool => $event->broadcastOn()->name === 'private-members.'.$this->reader->id
        && $event->broadcastAs() === 'read.updated'
        && $event->broadcastWith() === ['channel_id' => $this->general->id, 'last_read_message_id' => $message->id]);
});

test('reading needs a Message of that Channel, and sight of it', function () {
    $elsewhere = write($this->writer, $this->random);
    $this->actingAs($this->reader);

    $this->postJson(route('channels.read', $this->general), ['message_id' => $elsewhere->id])->assertJsonValidationErrors('message_id');

    ChannelOverride::factory()->for($this->general)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
    $this->postJson(route('channels.read', $this->general), ['message_id' => 1])->assertNotFound();
});

test('Mentions of the Member count separately, directly, through a Role and through Everyone', function () {
    $team = Role::factory()->create(['name' => 'Team']);
    $this->reader->roles()->attach($team);
    $this->actingAs(owner());

    foreach (['@reader look', '@team look', '@everyone look', 'no mention', '@someone else'] as $body) {
        $this->post(route('channels.messages.store', $this->general), ['body' => $body]);
    }

    expect(unreadFor($this->reader->fresh()))->toBe([
        $this->general->id => ['unread' => 5, 'mentions' => 3],
    ]);
});

test('a Channel the Member can no longer see has no unread count', function () {
    write($this->writer, $this->general);
    ChannelOverride::factory()->for($this->general)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);

    expect(unreadFor($this->reader))->toBe([]);
});

test('a new Message is told to everyone else who can view the Channel, without content', function () {
    Event::fake([ChannelActivity::class]);
    $hidden = Role::factory()->create();
    $insider = memberWith($hidden);
    ChannelOverride::factory()->for($this->general)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
    ChannelOverride::factory()->for($this->general)->for($hidden)->create(['allow' => [Permission::ViewChannel->value]]);

    $this->actingAs($insider)->post(route('channels.messages.store', $this->general), ['body' => 'secret']);

    $message = Message::query()->sole();
    Event::assertDispatched(ChannelActivity::class, function (ChannelActivity $event) use ($message): bool {
        $channels = array_map(fn ($channel) => $channel->name, $event->broadcastOn());

        // The Owner sees everything; the reader and writer can't see this Channel.
        return $channels === ['private-members.'.owner()->id]
            && $event->broadcastAs() === 'unread.updated'
            && $event->broadcastWith() === ['channel_id' => $this->general->id, 'message_id' => $message->id];
    });
});

test('only the Member may listen on their own channel', function () {
    useReverbForAuth();

    $this->actingAs($this->reader)
        ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-members.'.$this->reader->id])
        ->assertOk();
    $this->actingAs($this->reader)
        ->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-members.'.$this->writer->id])
        ->assertForbidden();
});

function useReverbForAuth(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
    ]);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');
}
