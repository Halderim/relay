<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Members were added to a Direct Conversation (or started one): told on their
 * own channels, so it appears in their sidebar without a reload.
 */
class DirectConversationJoined implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $memberIds
     */
    public function __construct(
        public readonly array $memberIds,
        public readonly int $conversationId,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel('members.'.$id), $this->memberIds);
    }

    public function broadcastAs(): string
    {
        return 'direct.joined';
    }

    /**
     * @return array{id: int}
     */
    public function broadcastWith(): array
    {
        return ['id' => $this->conversationId];
    }
}
