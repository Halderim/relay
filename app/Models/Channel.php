<?php

namespace App\Models;

use App\Chat\Conversation;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A named, persistent text conversation that belongs to the Instance.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string|null $description
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Category $category
 * @property-read Collection<int, ChannelOverride> $overrides
 */
#[Fillable(['name', 'description', 'position'])]
class Channel extends Model implements Conversation
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    /**
     * The first Channel in sidebar order that passes the check, if any.
     *
     * @param  callable(self): bool  $visible
     */
    public static function firstInSidebar(callable $visible): ?self
    {
        return static::query()
            ->select('channels.*')
            ->join('categories', 'categories.id', '=', 'channels.category_id')
            ->orderBy('categories.position')
            ->orderBy('categories.id')
            ->orderBy('channels.position')
            ->orderBy('channels.id')
            ->lazy()
            ->first($visible);
    }

    /**
     * Create a Channel at the end of the given Category.
     */
    public static function createLast(Category $category, string $name, ?string $description = null): self
    {
        return $category->channels()->create([
            'name' => $name,
            'description' => $description,
            'position' => ($category->channels()->max('position') ?? -1) + 1,
        ]);
    }

    /**
     * Swap places with the neighbouring Channel above or below in its Category.
     */
    public function move(string $direction): void
    {
        Category::reorder($this->category->channels()->get(), $this, $direction);
    }

    /**
     * Move the Channel to the end of another Category.
     */
    public function moveTo(Category $category): void
    {
        if ($category->id === $this->category_id) {
            return;
        }

        $this->category()->associate($category);
        $this->position = ($category->channels()->max('position') ?? -1) + 1;
        $this->save();
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<ChannelOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(ChannelOverride::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function broadcastName(): string
    {
        return 'channels.'.$this->id;
    }

    public function foreignKeyColumn(): string
    {
        return 'channel_id';
    }

    public function reference(): array
    {
        return ['type' => 'channel', 'id' => $this->id];
    }

    public function url(?int $focusMessageId = null): string
    {
        return $focusMessageId === null
            ? route('channels.show', $this)
            : route('channels.show', [$this, 'message' => $focusMessageId]).'#message-'.$focusMessageId;
    }

    public function titleFor(Member $viewer): string
    {
        return '#'.$this->name;
    }

    protected static function booted(): void
    {
        // The database drops the Messages with the Channel; their Attachments'
        // files are erased here (ADR 0004).
        static::deleting(function (Channel $channel): void {
            Attachment::query()
                ->whereIn('message_id', $channel->messages()->select('id'))
                ->each(fn (Attachment $attachment) => $attachment->delete());
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }
}
