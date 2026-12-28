<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\DirectConversation;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new Message in a Channel or Direct Conversation, told to everyone else who
 * may read it so their clients mark it unread. For Channels it carries no
 * content; in a Direct Conversation every recipient is a participant, so it
 * carries the author and an excerpt for the browser notification.
 */
class ConversationActivity implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $memberIds
     */
    public function __construct(
        public readonly array $memberIds,
        public readonly Message $message,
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
     * @return array{type: string, id: int, message_id: int, author_id?: int|null, author?: string|null, excerpt?: string}
     */
    public function broadcastWith(): array
    {
        $conversation = $this->message->conversation();
        $payload = [...$conversation->reference(), 'message_id' => $this->message->id];

        if ($conversation instanceof DirectConversation) {
            // author_id lets a client keep quiet about a Member its reader Blocked.
            $payload['author_id'] = $this->message->member_id;
            $payload['author'] = $this->message->loadMissing('author')->author?->display_name;
            $payload['excerpt'] = MessageResource::excerpt($this->message->body);
        }

        return $payload;
    }
}
