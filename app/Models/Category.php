<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A named group of Channels in the sidebar.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'position'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * Create a Category at the end of the sidebar.
     */
    public static function createLast(string $name): self
    {
        return static::query()->create([
            'name' => $name,
            'position' => (static::query()->max('position') ?? -1) + 1,
        ]);
    }

    /**
     * Swap places with the neighbouring Category above or below.
     */
    public function move(string $direction): void
    {
        static::reorder(static::query()->ordered()->get(), $this, $direction);
    }

    /**
     * Moves one of the ordered models one place up or down and numbers them all from 0.
     *
     * @template TModel of Category|Channel
     *
     * @param  Collection<int, TModel>  $ordered
     * @param  TModel  $model
     */
    public static function reorder(Collection $ordered, Model $model, string $direction): void
    {
        $models = $ordered->values()->all();
        $index = array_search($model->getKey(), array_map(fn (Model $m) => $m->getKey(), $models), true);
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index === false || ! isset($models[$target])) {
            return;
        }

        [$models[$index], $models[$target]] = [$models[$target], $models[$index]];

        DB::transaction(function () use ($models): void {
            foreach ($models as $position => $sibling) {
                $sibling->forceFill(['position' => $position])->save();
            }
        });
    }

    /**
     * The Channels of this Category, in sidebar order.
     *
     * @return HasMany<Channel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Sidebar order.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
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
