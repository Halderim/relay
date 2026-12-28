<?php

namespace App\Models;

use App\Chat\Conversation;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laravel\Scout\Attributes\SearchUsingFullText;
use Laravel\Scout\Searchable;
use LogicException;

/**
 * One post in a Channel. The body is the raw Markdown text; the client renders it.
 *
 * @property int $id
 * @property int|null $channel_id
 * @property int|null $direct_conversation_id
 * @property int|null $member_id
 * @property int|null $reply_to_id
 * @property bool $is_reply
 * @property string $body
 * @property Carbon|null $edited_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Channel|null $channel
 * @property-read DirectConversation|null $directConversation
 * @property-read Member|null $author
 * @property-read Message|null $replyTo
 * @property-read Collection<int, Reaction> $reactions
 * @property-read Collection<int, Mention> $mentions
 * @property-read Collection<int, Attachment> $attachments
 */
#[Fillable(['body'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory, Searchable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_reply' => false,
    ];

    protected static function booted(): void
    {
        // The database drops the rows with the Message; deleting them one by one
        // also erases their files (ADR 0004).
        static::deleting(function (Message $message): void {
            $message->attachments()->each(fn (Attachment $attachment) => $attachment->delete());
        });
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<DirectConversation, $this>
     */
    public function directConversation(): BelongsTo
    {
        return $this->belongsTo(DirectConversation::class);
    }

    /**
     * Where it was posted: its Channel or its Direct Conversation.
     */
    public function conversation(): Conversation
    {
        $conversation = $this->channel_id !== null ? $this->channel : $this->directConversation;

        if ($conversation === null) {
            throw new LogicException("Message [{$this->id}] belongs to no Conversation.");
        }

        return $conversation;
    }

    /**
     * The Member who wrote it, or null for the Deleted Member.
     *
     * @return BelongsTo<Member, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    /**
     * The earlier Message this one answers, or null if it isn't a Reply or the
     * original was deleted (see is_reply).
     *
     * @return BelongsTo<Message, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    /**
     * @return HasMany<Reaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    /**
     * @return HasMany<Mention, $this>
     */
    public function mentions(): HasMany
    {
        return $this->hasMany(Mention::class);
    }

    /**
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Answer an earlier Message.
     */
    public function replyingTo(Message $original): static
    {
        $this->replyTo()->associate($original);
        $this->is_reply = true;

        return $this;
    }

    /**
     * Overwrite the body. No history is kept (ADR 0004), only the edited marker.
     */
    public function edit(string $body): void
    {
        if ($body === $this->body) {
            return;
        }

        $this->forceFill(['body' => $body, 'edited_at' => now()])->save();
    }

    /**
     * Only the text is searched, on its FULLTEXT index (App\Search\MessageSearchEngine).
     *
     * @return array<string, string>
     */
    #[SearchUsingFullText(['body'])]
    public function toSearchableArray(): array
    {
        return ['body' => $this->body];
    }

    /**
     * The relations a Message needs to be shown in history or sent live.
     *
     * @return list<string>
     */
    public static function displayRelations(): array
    {
        return ['author', 'replyTo.author', 'reactions', 'mentions', 'attachments'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'is_reply' => 'boolean',
        ];
    }
}
