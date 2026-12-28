<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Message's body was overwritten. Carries the whole Message, so viewers replace it.
 */
class MessageEdited implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->message->conversation()->broadcastName());
    }

    public function broadcastAs(): string
    {
        return 'message.edited';
    }

    /**
     * @return array{message: array<string, mixed>}
     */
    public function broadcastWith(): array
    {
        return ['message' => (new MessageResource($this->message->loadMissing(Message::displayRelations())))->resolve()];
    }
}
