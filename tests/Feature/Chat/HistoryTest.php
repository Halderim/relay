<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Channel;
use App\Models\Message;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Opens a Channel the way the client does on navigation, returning the Inertia page.
 */
function openChannel(Channel $channel): array
{
    return test()->get(route('channels.show', $channel), inertiaHeaders())->assertOk()->json();
}

/**
 * Asks for the next (older) history page the way the client's InfiniteScroll does.
 */
function olderHistory(Channel $channel, string $cursor): array
{
    return test()->get(route('channels.show', ['channel' => $channel, 'cursor' => $cursor]), [
        ...inertiaHeaders(),
        'X-Inertia-Partial-Component' => 'channels/Show',
        'X-Inertia-Partial-Data' => 'messages',
        'X-Inertia-Infinite-Scroll-Merge-Intent' => 'append',
    ])->assertOk()->json();
}

/**
 * @return array<string, string>
 */
function inertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ];
}

test('a Channel opens on its newest Messages, newest first', function () {
    $channel = Channel::factory()->create();
    $messages = Message::factory()->for($channel)->count(60)->create();

    $this->actingAs(owner())
        ->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 50)
            ->where('messages.data.0.id', $messages->last()->id)
            ->where('messages.data.49.id', $messages[10]->id));
});

test('history loads backwards from the newest Message with a cursor until it reaches the first', function () {
    $channel = Channel::factory()->create();
    $ids = Message::factory()->for($channel)->count(120)->create()->pluck('id')->reverse()->values();

    $this->actingAs(owner());

    $first = openChannel($channel);
    expect(array_column($first['props']['messages']['data'], 'id'))->toBe($ids->slice(0, 50)->values()->all())
        ->and($first['scrollProps']['messages']['pageName'])->toBe('cursor')
        ->and($first['scrollProps']['messages']['nextPage'])->toBeString();

    $second = olderHistory($channel, $first['scrollProps']['messages']['nextPage']);
    expect(array_column($second['props']['messages']['data'], 'id'))->toBe($ids->slice(50, 50)->values()->all())
        ->and($second['mergeProps'])->toBe(['messages.data'])
        ->and($second['props'])->not->toHaveKey('sidebar');

    $third = olderHistory($channel, $second['scrollProps']['messages']['nextPage']);
    expect(array_column($third['props']['messages']['data'], 'id'))->toBe($ids->slice(100)->values()->all())
        ->and($third['scrollProps']['messages']['nextPage'])->toBeNull();
});

test('history is not skewed by Messages posted while scrolling back', function () {
    $channel = Channel::factory()->create();
    $ids = Message::factory()->for($channel)->count(60)->create()->pluck('id')->reverse()->values();

    $this->actingAs(owner());

    $first = openChannel($channel);

    Message::factory()->for($channel)->count(5)->create();

    $second = olderHistory($channel, $first['scrollProps']['messages']['nextPage']);
    expect(array_column($second['props']['messages']['data'], 'id'))->toBe($ids->slice(50)->values()->all());
});

test('a Channel without Messages has no older history', function () {
    $channel = Channel::factory()->create();

    $this->actingAs(owner());
    $page = openChannel($channel);

    expect($page['props']['messages']['data'])->toBe([])
        ->and($page['scrollProps']['messages']['nextPage'])->toBeNull();
});
