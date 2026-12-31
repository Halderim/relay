<?php

use App\Attachments\AttachmentStorage;
use App\Emoji\CustomEmojis;
use App\Events\CustomEmojiDeleted;
use App\Events\CustomEmojisAdded;
use App\Models\Channel;
use App\Models\CustomEmoji;
use App\Models\Member;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Event::fake([CustomEmojisAdded::class, CustomEmojiDeleted::class]);
    Storage::fake(AttachmentStorage::LOCAL);
    $this->member = Member::factory()->create();
});

/**
 * @param  array<int, string>  $names
 */
function addCustomEmojis(array $names, string $fixture = 'still.gif'): void
{
    app(CustomEmojis::class)->add(collect($names)->mapWithKeys(fn (string $name): array => [$name => [
        'name' => $name,
        'file' => UploadedFile::fake()->createWithContent($fixture, (string) file_get_contents(base_path("tests/Fixtures/emoji/{$fixture}"))),
    ]])->all());
}

test('every page brings the Custom Emojis by name, with their size', function () {
    addCustomEmojis(['wave']);
    addCustomEmojis(['cat'], 'animated.gif');
    [$wave, $cat] = CustomEmoji::query()->orderBy('id')->get()->all();

    $this->actingAs($this->member)
        ->get(route('channels.show', Channel::factory()->create()))
        ->assertInertia(fn (Assert $page) => $page->where('customEmojis', [
            ['name' => 'cat', 'url' => $cat->url(), 'still_url' => $cat->url().'/still', 'width' => 96, 'height' => 64],
            ['name' => 'wave', 'url' => $wave->url(), 'still_url' => $wave->url(), 'width' => 96, 'height' => 64],
        ]));
});

test('the list is sent again only after a change', function () {
    addCustomEmojis(['one', 'two', 'three']);
    $keys = [];
    $key = function () use (&$keys): string {
        $props = $this->actingAs($this->member)->get(route('profile.edit'))->viewData('page')['onceProps'];

        return $keys[] = (string) collect(array_keys($props))->first(fn (string $key): bool => str_starts_with($key, 'customEmojis.'));
    };

    $key();
    app(CustomEmojis::class)->delete(CustomEmoji::query()->where('name', 'one')->sole());
    $key();
    addCustomEmojis(['four']);
    $key();
    app(CustomEmojis::class)->delete(CustomEmoji::query()->where('name', 'four')->sole());
    addCustomEmojis(['five']);
    $key();

    expect(array_unique($keys))->toHaveCount(4)->and($key())->toBe($keys[3]);
});

test('Guests don\'t get the list', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('customEmojis', null));
});

test('new ones are told to every open tab, in events small enough for Reverb', function () {
    addCustomEmojis(array_map(fn (int $i): string => str_repeat('n', 30).sprintf('%02d', $i), range(1, 45)));

    Event::assertDispatchedTimes(CustomEmojisAdded::class, 3);
    Event::assertDispatched(CustomEmojisAdded::class, fn (CustomEmojisAdded $event): bool => $event->broadcastOn()->name === 'presence-instance'
        && $event->broadcastAs() === 'emojis.added'
        && strlen((string) json_encode($event->broadcastWith())) < 8000
        && array_keys($event->broadcastWith()['emojis'][0]) === ['name', 'url', 'still_url', 'width', 'height']);
});

test('a deleted one is told to every open tab', function () {
    addCustomEmojis(['wave']);
    app(CustomEmojis::class)->delete(CustomEmoji::query()->sole());

    Event::assertDispatched(CustomEmojiDeleted::class, fn (CustomEmojiDeleted $event): bool => $event->broadcastOn()->name === 'presence-instance'
        && $event->broadcastAs() === 'emojis.deleted'
        && $event->broadcastWith() === ['name' => 'wave']);
});
