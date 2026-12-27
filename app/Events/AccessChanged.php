<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * What the Member can see changed. Their tabs leave the private channels of the
 * conversations they lost, move away from one that is open, and refresh the
 * sidebar. Reverb can't unsubscribe from the server, so the client does it; a
 * client that ignores this still loses access on its next request.
 */
class AccessChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<array{type: string, id: int}>  $lost
     */
    public function __construct(public readonly int $memberId, public readonly array $lost) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('members.'.$this->memberId);
    }

    public function broadcastAs(): string
    {
        return 'access.changed';
    }

    /**
     * @return array{lost: list<array{type: string, id: int}>}
     */
    public function broadcastWith(): array
    {
        return ['lost' => $this->lost];
    }
}
