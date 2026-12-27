<?php

namespace App\Events;

use App\Chat\Conversation;
use App\Models\Member;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Member is typing in a Channel. Sent by the server, not whispered by the
 * client, so the name shown is the authenticated Member's. There is no "stopped"
 * event: clients drop the indicator after a few seconds without a new one.
 */
class MemberTyping implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly Member $member,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->conversation->broadcastName());
    }

    public function broadcastAs(): string
    {
        return 'typing';
    }

    /**
     * @return array{member: array{id: int, display_name: string}}
     */
    public function broadcastWith(): array
    {
        return ['member' => ['id' => $this->member->id, 'display_name' => $this->member->display_name]];
    }
}
