<?php

namespace App\Models;

use App\Joining\InviteState;
use Database\Factories\InviteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A link that lets its holder create an account, optionally limited in lifetime and number of uses.
 *
 * @property int $id
 * @property string $code
 * @property int $creator_id
 * @property Carbon|null $expires_at
 * @property int|null $max_uses
 * @property int $uses
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Member $creator
 */
#[Fillable(['expires_at', 'max_uses'])]
class Invite extends Model
{
    /** @use HasFactory<InviteFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Invite $invite): void {
            $invite->code ??= static::newCode();
        });
    }

    /**
     * A random code: 16 characters from an alphabet without look-alikes, enough
     * that guessing one is hopeless under the joining rate limit.
     */
    public static function newCode(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        return implode('', array_map(
            fn (): string => $alphabet[random_int(0, strlen($alphabet) - 1)],
            range(1, 16),
        ));
    }

    public function state(): InviteState
    {
        return match (true) {
            $this->revoked_at !== null => InviteState::Revoked,
            $this->expires_at?->isPast() ?? false => InviteState::Expired,
            $this->max_uses !== null && $this->uses >= $this->max_uses => InviteState::UsedUp,
            default => InviteState::Usable,
        };
    }

    public function revoke(): void
    {
        if ($this->revoked_at === null) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }

    public function url(): string
    {
        return route('invites.accept', $this->code);
    }

    /**
     * @param  Builder<Invite>  $query
     */
    public function scopeCreatedBy(Builder $query, Member $member): void
    {
        $query->where('creator_id', $member->id);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'creator_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }
}
