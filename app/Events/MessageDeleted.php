<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Message was erased. Only its id is sent: its content is gone (ADR 0004).
 */
class MessageDeleted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $channelId,
        public readonly int $messageId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('channels.'.$this->channelId);
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }

    /**
     * @return array{id: int}
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->messageId];
    }
}
