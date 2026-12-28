<?php

namespace App\Models;

use App\Members\DataExportStatus;
use App\Settings\Setting;
use App\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * A Member's export of their profile and own Messages: a JSON file built in the
 * queue (App\Jobs\ExportMemberData), offered for a while, then erased.
 *
 * @property int $id
 * @property int $member_id
 * @property DataExportStatus $status
 * @property string|null $path
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read Member $member
 */
class DataExport extends Model
{
    /** The private local disk; exports never go to shared storage such as S3. */
    public const DISK = 'local';

    /** How long one download link works; the profile page makes a new one on every visit. */
    public const URL_LIFETIME_MINUTES = 60;

    /**
     * How long a finished export is kept and offered: the retention Setting.
     */
    public static function keepDays(): int
    {
        return app(Settings::class)->int(Setting::DataExportRetentionDays);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => DataExportStatus::class, 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // The export job may have saved a new file since this model was loaded. Read
        // the path again under the row lock, which the job takes too (ExportMemberData).
        static::deleting(function (DataExport $export): void {
            $export->path = static::query()->whereKey($export->getKey())->lockForUpdate()->value('path');
        });

        // Erasure (ADR 0004): the file goes with the row, once it is really gone.
        static::deleted(function (DataExport $export): void {
            if ($export->path !== null) {
                $path = $export->path;
                DB::afterCommit(fn () => rescue(fn () => Storage::disk(self::DISK)->delete($path)));
            }
        });
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * A short-lived signed link to the file, relative so it works under any host.
     */
    public function downloadUrl(): string
    {
        return URL::temporarySignedRoute('exports.show', now()->addMinutes(self::URL_LIFETIME_MINUTES), ['export' => $this->id], absolute: false);
    }

    public function expiresAt(): ?CarbonInterface
    {
        return $this->completed_at?->copy()->addDays(self::keepDays());
    }
}
