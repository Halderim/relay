<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new Message in a Channel, told to each Member who may view it on their own
 * channel, so their sidebar can mark it unread. Carries no content.
 */
class ChannelActivity implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $memberIds
     */
    public function __construct(
        public readonly array $memberIds,
        public readonly int $channelId,
        public readonly int $messageId,
    ) {}

    /**
     * One event for all of them; the broadcaster sends it in batches of 100 channels.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel('members.'.$id), $this->memberIds);
    }

    public function broadcastAs(): string
    {
        return 'unread.updated';
    }

    /**
     * @return array{channel_id: int, message_id: int}
     */
    public function broadcastWith(): array
    {
        return ['channel_id' => $this->channelId, 'message_id' => $this->messageId];
    }
}
