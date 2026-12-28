<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The Member was put in or out of Timeout, or Banned: their open tabs reload,
 * so the composer locks or unlocks, or a Banned Member is logged out.
 */
class MemberModerated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly int $memberId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('members.'.$this->memberId);
    }

    public function broadcastAs(): string
    {
        return 'moderation.updated';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
