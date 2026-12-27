<?php

namespace App\Models;

use App\Moderation\ModerationAction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One moderation action in the Moderation Log. Written only by
 * App\Moderation\Moderation, never changed afterwards.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property int|null $target_id
 * @property ModerationAction $action
 * @property string|null $reason
 * @property CarbonInterface|null $until
 * @property Carbon $created_at
 * @property-read Member|null $actor
 * @property-read Member|null $target
 */
class ModerationLogEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'moderation_log';

    /**
     * @return BelongsTo<Member, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'actor_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'target_id');
    }

    protected function casts(): array
    {
        return [
            'action' => ModerationAction::class,
            'until' => 'datetime',
        ];
    }
}
