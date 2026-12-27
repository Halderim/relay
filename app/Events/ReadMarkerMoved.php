<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The Member read a Channel up to a Message, so their other tabs clear its unread marker.
 */
class ReadMarkerMoved implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $memberId,
        public readonly int $channelId,
        public readonly int $lastReadMessageId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('members.'.$this->memberId);
    }

    public function broadcastAs(): string
    {
        return 'read.updated';
    }

    /**
     * @return array{channel_id: int, last_read_message_id: int}
     */
    public function broadcastWith(): array
    {
        return ['channel_id' => $this->channelId, 'last_read_message_id' => $this->lastReadMessageId];
    }
}
