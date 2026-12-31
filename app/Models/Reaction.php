<?php

namespace App\Models;

use Database\Factories\ReactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Member's emoji on one Message: a Unicode emoji, or a Custom Emoji as :name:.
 *
 * @property int $id
 * @property int $message_id
 * @property int $member_id
 * @property string $emoji
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Message $message
 * @property-read Member $member
 */
class Reaction extends Model
{
    /** @use HasFactory<ReactionFactory> */
    use HasFactory;

    /**
     * An emoji, possibly with skin tone, variation selector, keycap or zero-width
     * joiner sequences; no text. Checked as a whole, so "😀 hi" is refused.
     */
    public const EMOJI_PATTERN = '/^(?:[#*0-9]\x{FE0F}?\x{20E3}|(?:\p{Extended_Pictographic}|\p{Regional_Indicator})(?:[\x{FE0F}\x{1F3FB}-\x{1F3FF}\x{E0020}-\x{E007F}]|\p{Regional_Indicator}|\x{200D}\p{Extended_Pictographic})*)$/u';

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
