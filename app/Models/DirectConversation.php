<?php

namespace App\Models;

use App\Chat\Conversation;
use Database\Factories\DirectConversationFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A private conversation of 2 to 10 Members. There is no owner: every
 * participant may add others, up to the limit, and leave.
 *
 * @property int $id
 * @property Carbon|null $last_message_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Member> $participants
 */
class DirectConversation extends Model implements Conversation
{
    /** @use HasFactory<DirectConversationFactory> */
    use HasFactory;

    public const MAX_PARTICIPANTS = 10;

    protected static function booted(): void
    {
        // The database drops the Messages with it; their Attachments' files are
        // erased here (ADR 0004).
        static::deleting(function (DirectConversation $conversation): void {
            Attachment::query()
                ->whereIn('message_id', $conversation->messages()->select('id'))
                ->each(fn (Attachment $attachment) => $attachment->delete());
        });
    }

    /**
     * @return BelongsToMany<Member, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Member::class)->withPivot('joined_at');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Fewer than two participants left: a read-only archive for the last one,
     * who can still read and leave (the spec's 2–10 participants).
     */
    public function isArchived(): bool
    {
        $count = $this->relationLoaded('participants')
            ? $this->participants->count()
            : $this->participants()->count();

        return $count < 2;
    }

    public function hasParticipant(Member $member): bool
    {
        return $this->relationLoaded('participants')
            ? $this->participants->contains('id', $member->id)
            : $this->participants()->whereKey($member->id)->exists();
    }

    /**
     * The other participants' names, which is how a Member sees the conversation.
     */
    public function titleFor(Member $viewer): string
    {
        $others = $this->participants->reject(fn (Member $member): bool => $member->id === $viewer->id);

        return $others->isEmpty()
            ? (string) __('chat.direct_alone')
            : $others->sortBy(fn (Member $member): string => mb_strtolower($member->display_name))->pluck('display_name')->join(', ');
    }

    public function broadcastName(): string
    {
        return 'direct.'.$this->id;
    }

    public function foreignKeyColumn(): string
    {
        return 'direct_conversation_id';
    }

    public function reference(): array
    {
        return ['type' => 'direct', 'id' => $this->id];
    }

    public function url(?int $focusMessageId = null): string
    {
        return $focusMessageId === null
            ? route('direct.show', $this)
            : route('direct.show', [$this, 'message' => $focusMessageId]).'#message-'.$focusMessageId;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }
}
