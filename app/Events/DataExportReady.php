<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The Member's export is ready: an open profile page reloads to offer it.
 */
class DataExportReady implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly int $memberId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('members.'.$this->memberId);
    }

    public function broadcastAs(): string
    {
        return 'export.ready';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
