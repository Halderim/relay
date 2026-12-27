<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reference inside a Message to a Member or a Role that notifies them.
 * Exactly one of member_id and role_id is set.
 *
 * @property int $id
 * @property int $message_id
 * @property int|null $member_id
 * @property int|null $role_id
 * @property-read Message $message
 */
class Mention extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
