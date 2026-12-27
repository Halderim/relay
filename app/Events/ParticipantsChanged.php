<?php

namespace App\Events;

use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone joined or left a Direct Conversation: its participants' clients
 * update its name and member list.
 */
class ParticipantsChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly DirectConversation $conversation) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->conversation->broadcastName());
    }

    public function broadcastAs(): string
    {
        return 'participants.updated';
    }

    /**
     * @return array{participants: array<int, array<string, mixed>>}
     */
    public function broadcastWith(): array
    {
        return ['participants' => $this->conversation->participants()->get()
            ->map(fn (Member $member): array => $member->only(['id', 'username', 'display_name', 'avatar']))
            ->values()
            ->all()];
    }
}
