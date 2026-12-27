<?php

namespace App\Models;

use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 */
#[Fillable(['name', 'description', 'position'])]
class Channel extends Model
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
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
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
