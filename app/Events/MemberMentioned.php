<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Members were Mentioned, directly or through a Role. Each gets it on their own
 * channel, with enough of the Message for a browser notification. Only sent to
 * Members who may view the Channel.
 */
class MemberMentioned implements ShouldBroadcastNow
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
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel('members.'.$id), $this->memberIds);
    }

    public function broadcastAs(): string
    {
        return 'mention.received';
    }

    /**
     * @return array{channel_id: int, channel_name: string, message_id: int, author: string|null, excerpt: string}
     */
    public function broadcastWith(): array
    {
        $message = $this->message->loadMissing(['author', 'channel']);

        return [
            'channel_id' => $message->channel_id,
            'channel_name' => $message->channel->name,
            'message_id' => $message->id,
            'author' => $message->author?->display_name,
            'excerpt' => MessageResource::excerpt($message->body),
        ];
    }
}
