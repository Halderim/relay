<?php

namespace App\Models;

use App\Attachments\AttachmentStorage;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A file attached to a Message. Served only through short-lived signed URLs,
 * after checking that the viewer may see the Message (AttachmentController).
 *
 * @property int $id
 * @property int $message_id
 * @property string $disk
 * @property string $path
 * @property string|null $thumbnail_path
 * @property string $name
 * @property string $mime_type
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Message $message
 */
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /**
     * Raster formats browsers show without running anything. SVG is left out on
     * purpose: it can carry scripts, so it is only ever downloaded.
     */
    public const INLINE_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected static function booted(): void
    {
        // A thumbnail job may have saved a path since this model was loaded. Read it
        // again under the row lock, which the job takes too (GenerateThumbnail).
        static::deleting(function (Attachment $attachment): void {
            $attachment->thumbnail_path = static::query()->whereKey($attachment->getKey())->lockForUpdate()->value('thumbnail_path');
        });

        // Erasure (ADR 0004): the files go with the row, once it is really gone.
        static::deleted(function (Attachment $attachment): void {
            $paths = array_values(array_filter([$attachment->path, $attachment->thumbnail_path]));

            DB::afterCommit(function () use ($attachment, $paths): void {
                rescue(fn () => app(AttachmentStorage::class)->disk($attachment->disk)->delete($paths));
            });
        });
    }

    /**
     * In a transaction, so the lock the deleting hook takes holds until the row is gone.
     */
    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * Whether it is an image the browser may show inline.
     */
    public function isImage(): bool
    {
        return in_array($this->mime_type, self::INLINE_IMAGE_TYPES, true) && $this->width !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }
}
