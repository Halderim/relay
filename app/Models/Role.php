<?php

namespace App\Models;

use App\Access\Permission;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A named, ranked set of Permissions assigned to Members.
 *
 * @property int $id
 * @property string $name
 * @property int $rank
 * @property list<string> $permissions
 * @property bool|null $is_everyone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'permissions'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * The Everyone Role, which every Member implicitly holds. It is created by its migration.
     */
    public static function everyone(): self
    {
        return static::query()->where('is_everyone', true)->first()
            ?? throw new LogicException('The Everyone Role is missing.');
    }

    /**
     * Create a Role below every other Role except Everyone.
     *
     * @param  list<string>  $permissions
     */
    public static function createLowest(string $name, array $permissions = []): self
    {
        return DB::transaction(function () use ($name, $permissions): self {
            static::query()->whereNull('is_everyone')->increment('rank');

            $role = new self(['name' => $name, 'permissions' => $permissions]);
            $role->rank = 1;
            $role->save();

            return $role;
        });
    }

    /**
     * How the Role is Mentioned: "@" and its name in lowercase with spaces as
     * hyphens ("Event Team" is @event-team). Everyone is always @everyone.
     */
    public function mentionName(): string
    {
        return $this->isEveryone() ? 'everyone' : (string) preg_replace('/\s+/u', '-', mb_strtolower(trim($this->name)));
    }

    public function isEveryone(): bool
    {
        return $this->is_everyone === true;
    }

    public function grants(Permission $permission): bool
    {
        return in_array($permission->value, $this->permissions, true);
    }

    /**
     * Every Role but Everyone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignable(Builder $query): void
    {
        $query->whereNull('is_everyone');
    }

    /**
     * @return BelongsToMany<Member, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Member::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'permissions' => 'array',
            'is_everyone' => 'boolean',
        ];
    }
}
