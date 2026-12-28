<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How far a Member has read in a Channel: every Message up to and including
 * last_read_message_id counts as read.
 *
 * @property int $id
 * @property int $member_id
 * @property int $channel_id
 * @property int $last_read_message_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ReadMarker extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_read_message_id' => 'integer',
        ];
    }
}
