<?php

namespace App\Events;

use App\Models\CustomEmoji;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * New Custom Emojis, told to every open tab, which adds them to its list.
 */
class CustomEmojisAdded implements ShouldBroadcastNow
{
    use Dispatchable;

    /** So many stay well below the 10 KB Reverb takes per event. */
    public const PER_EVENT = 20;

    /**
     * @param  array<int, CustomEmoji>  $emojis  at most PER_EVENT
     */
    public function __construct(public readonly array $emojis) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('instance');
    }

    public function broadcastAs(): string
    {
        return 'emojis.added';
    }

    /**
     * @return array{emojis: array<int, array{name: string, url: string, still_url: string, width: int, height: int}>}
     */
    public function broadcastWith(): array
    {
        return ['emojis' => array_map(fn (CustomEmoji $emoji): array => $emoji->forClient(), $this->emojis)];
    }
}
