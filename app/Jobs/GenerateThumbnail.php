<?php

namespace App\Jobs;

use App\Attachments\AttachmentStorage;
use App\Events\MessageEdited;
use App\Http\Controllers\Chat\MessageController;
use App\Models\Attachment;
use App\Models\Message;
use GdImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Scales an image Attachment down for the Message list. Until it is done, or if
 * it fails, the client shows the original image instead, so nothing waits on it.
 */
class GenerateThumbnail implements ShouldQueue
{
    use Queueable;

    /** The longest side of a thumbnail, in pixels: twice the size it is shown at. */
    public const MAX_EDGE = 640;

    /** Larger images aren't decoded, to bound memory (see docker/php.ini); they are shown as they are. */
    public const MAX_PIXELS = 25_000_000;

    /** GIFs keep their animation, so they are never replaced by a still thumbnail. */
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public int $timeout = 60;

    public function __construct(public readonly int $attachmentId)
    {
        // The worker must not look for an Attachment that isn't committed yet.
        $this->afterCommit();
    }

    /**
     * Whether the Attachment gets a thumbnail: a supported image, larger than a
     * thumbnail and small enough to decode.
     */
    public static function wanted(Attachment $attachment): bool
    {
        return in_array($attachment->mime_type, self::TYPES, true)
            && $attachment->width !== null && $attachment->height !== null
            && max($attachment->width, $attachment->height) > self::MAX_EDGE
            && $attachment->width * $attachment->height <= self::MAX_PIXELS;
    }

    public function handle(AttachmentStorage $storage): void
    {
        $attachment = Attachment::query()->find($this->attachmentId);

        // The Message was deleted in the meantime; nothing to do.
        if ($attachment === null || $attachment->thumbnail_path !== null || ! self::wanted($attachment)) {
            return;
        }

        $disk = $storage->disk($attachment->disk);
        $source = @imagecreatefromstring((string) $disk->get($attachment->path));

        // Not decodable after all: it stays shown as the original.
        if (! $source instanceof GdImage) {
            return;
        }

        $thumbnail = $this->scale($source, (int) $attachment->width, (int) $attachment->height);
        [$bytes, $extension] = $this->encode($thumbnail);

        $path = 'thumbnails/'.Str::lower((string) Str::ulid()).'.'.$extension;
        $disk->put($path, $bytes);
        $attachment->forceFill(['thumbnail_path' => $path])->save();

        // Others' clients swap the original for the thumbnail.
        $message = Message::query()->with(Message::displayRelations())->find($attachment->message_id);

        if ($message !== null) {
            MessageController::broadcast(new MessageEdited($message));
        }
    }

    private function scale(GdImage $source, int $width, int $height): GdImage
    {
        $ratio = self::MAX_EDGE / max($width, $height);
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        $thumbnail = imagecreatetruecolor($targetWidth, $targetHeight);
        // Keep transparency of PNGs and WebPs.
        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $thumbnail;
    }

    /**
     * @return array{0: string, 1: string} the encoded image and its file extension
     */
    private function encode(GdImage $image): array
    {
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($image, null, 80);

        if (! $webp) {
            ob_clean();
            imagepng($image);
        }

        return [(string) ob_get_clean(), $webp ? 'webp' : 'png'];
    }
}
