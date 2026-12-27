<?php

namespace App\Attachments;

use App\Jobs\GenerateThumbnail;
use App\Models\Attachment;
use App\Models\Message;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores uploaded files as a Message's Attachments and hands out the signed
 * URLs they are served through.
 */
class Attachments
{
    /** How long a signed Attachment URL works. The client fetches fresh ones after that. */
    public const URL_LIFETIME_MINUTES = 30;

    public function __construct(private readonly AttachmentStorage $storage) {}

    /**
     * Store the files and their rows. If any file fails, the files already
     * stored are removed again before the exception is passed on, so the caller's
     * transaction can roll back without leaving files behind.
     *
     * @param  array<int, UploadedFile>  $files  validated against the Settings
     * @return Collection<int, Attachment>
     */
    public function attach(Message $message, array $files): Collection
    {
        $disk = $this->storage->uploadDisk();
        $filesystem = $this->storage->disk($disk);
        $stored = [];

        try {
            $attachments = collect($files)->map(function (UploadedFile $file) use ($message, $disk, $filesystem, &$stored): Attachment {
                $extension = strtolower($file->getClientOriginalExtension());
                $path = Str::lower((string) Str::ulid()).'.'.$extension;
                $filesystem->putFileAs('', $file, $path);
                $stored[] = $path;

                $mime = $file->getMimeType() ?? 'application/octet-stream';
                [$width, $height] = $this->dimensions($file, $mime);

                return $message->attachments()->forceCreate([
                    'disk' => $disk,
                    'path' => $path,
                    'name' => self::displayName($file->getClientOriginalName()),
                    'mime_type' => $mime,
                    'size' => (int) $file->getSize(),
                    'width' => $width,
                    'height' => $height,
                ]);
            });
        } catch (Throwable $exception) {
            rescue(fn () => $filesystem->delete($stored));

            throw $exception;
        }

        $attachments
            ->filter(fn (Attachment $attachment): bool => GenerateThumbnail::wanted($attachment))
            ->each(fn (Attachment $attachment) => GenerateThumbnail::dispatch($attachment->id));

        return $attachments;
    }

    /**
     * The signed URL of the file, or of its thumbnail. Relative, so it works
     * whichever host the Instance is reached through, also when the queue builds
     * it (thumbnails) without a request to take the host from.
     */
    public static function url(Attachment $attachment, bool $thumbnail = false): string
    {
        return URL::temporarySignedRoute(
            'attachments.show',
            now()->addMinutes(self::URL_LIFETIME_MINUTES),
            array_filter(['attachment' => $attachment->id, 'thumbnail' => $thumbnail ? 1 : null]),
            absolute: false,
        );
    }

    /**
     * Width and height of an image the browser may show inline; nulls for
     * anything else, including a file that only claims to be an image.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function dimensions(UploadedFile $file, string $mime): array
    {
        if (! in_array($mime, Attachment::INLINE_IMAGE_TYPES, true)) {
            return [null, null];
        }

        $size = @getimagesize($file->getRealPath());

        return is_array($size) && $size[0] > 0 && $size[1] > 0 ? [$size[0], $size[1]] : [null, null];
    }

    /**
     * The uploaded name without any path or control characters, as shown to others.
     */
    private static function displayName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', basename(str_replace('\\', '/', $name))));

        return mb_substr($name !== '' ? $name : 'file', -200);
    }
}
