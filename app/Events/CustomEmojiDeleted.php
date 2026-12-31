<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Custom Emoji is gone: every open tab shows its name as text again
 * and drops the Reactions with it.
 */
class CustomEmojiDeleted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly string $name) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('instance');
    }

    public function broadcastAs(): string
    {
        return 'emojis.deleted';
    }

    /**
     * @return array{name: string}
     */
    public function broadcastWith(): array
    {
        return ['name' => $this->name];
    }
}
