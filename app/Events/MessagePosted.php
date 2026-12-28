<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Message was posted in a Channel. Broadcast right away instead of through the
 * queue: the worker polls, and live delivery shouldn't wait for it.
 */
class MessagePosted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->message->conversation()->broadcastName());
    }

    public function broadcastAs(): string
    {
        return 'message.posted';
    }

    /**
     * The same shape as a Message in the Channel's history.
     *
     * @return array{message: array<string, mixed>}
     */
    public function broadcastWith(): array
    {
        return ['message' => (new MessageResource($this->message->loadMissing(Message::displayRelations())))->resolve()];
    }
}
