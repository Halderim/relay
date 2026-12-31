<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An image with a unique name that every Member can use in Messages and
 * Reactions. Added and deleted through App\Emoji\CustomEmojis, never changed.
 *
 * @property int $id
 * @property string $name
 * @property string $disk
 * @property string $path
 * @property string $mime
 * @property string|null $still_path
 * @property int $width
 * @property int $height
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomEmoji extends Model
{
    public const NAME_PATTERN = '/^[a-z0-9_]{2,32}$/D';

    /** How a Reaction names one. */
    public const REACTION_PATTERN = '/^:[a-z0-9_]{2,32}:$/D';

    protected $table = 'custom_emojis';

    /**
     * Members' Reactions with it.
     *
     * @return Builder<Reaction>
     */
    public function reactions(): Builder
    {
        return Reaction::query()->where('emoji', ":{$this->name}:");
    }

    /**
     * Relative, so it works under any host, and different for every file, so it
     * can be cached for good.
     */
    public function url(): string
    {
        return route('emojis.show', ['emoji' => $this->id, 'version' => $this->version()], absolute: false);
    }

    /**
     * The image without motion: the first frame of an animated one, else the image itself.
     */
    public function stillUrl(): string
    {
        return $this->still_path === null
            ? $this->url()
            : route('emojis.still', ['emoji' => $this->id, 'version' => $this->version()], absolute: false);
    }

    /**
     * What the client needs to show it, its size included, so that nothing
     * moves when the image arrives.
     *
     * @return array{name: string, url: string, still_url: string, width: int, height: int}
     */
    public function forClient(): array
    {
        return [
            'name' => $this->name,
            'url' => $this->url(),
            'still_url' => $this->stillUrl(),
            'width' => $this->width,
            'height' => $this->height,
        ];
    }

    public function version(): string
    {
        return substr(hash('sha256', $this->path), 0, 16);
    }
}
