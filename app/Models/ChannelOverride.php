<?php

namespace App\Models;

use App\Access\Permission;
use Database\Factories\ChannelOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An allow or deny of specific Permissions for a Role within one Channel.
 *
 * @property int $id
 * @property int $channel_id
 * @property int $role_id
 * @property list<string> $allow
 * @property list<string> $deny
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Channel $channel
 * @property-read Role $role
 */
#[Fillable(['role_id', 'allow', 'deny'])]
class ChannelOverride extends Model
{
    /** @use HasFactory<ChannelOverrideFactory> */
    use HasFactory;

    public function allows(Permission $permission): bool
    {
        return in_array($permission->value, $this->allow, true);
    }

    public function denies(Permission $permission): bool
    {
        return in_array($permission->value, $this->deny, true);
    }

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allow' => 'array',
            'deny' => 'array',
        ];
    }
}
