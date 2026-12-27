<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Member took back a Reaction. Viewers apply it to the Message's grouped Reactions.
 */
class ReactionRemoved implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $channelId,
        public readonly int $messageId,
        public readonly int $memberId,
        public readonly string $emoji,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('channels.'.$this->channelId);
    }

    public function broadcastAs(): string
    {
        return 'reaction.removed';
    }

    /**
     * @return array{message_id: int, member_id: int, emoji: string}
     */
    public function broadcastWith(): array
    {
        return ['message_id' => $this->messageId, 'member_id' => $this->memberId, 'emoji' => $this->emoji];
    }
}
