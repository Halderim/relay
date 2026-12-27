<?php

namespace App\Members;

use App\Attachments\AttachmentStorage;
use App\Models\Member;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Members' avatars: cropped to a square, scaled down and stored as WebP on the
 * Attachment storage (the storage Setting), so the original upload, with its
 * metadata such as GPS positions, is never kept.
 */
class Avatars
{
    /** Pixels per side of a stored avatar: twice the largest size it is shown at. */
    public const SIZE = 256;

    /** Larger uploads aren't decoded, to bound memory (see docker/php.ini). */
    public const MAX_PIXELS = 25_000_000;

    public function __construct(private readonly AttachmentStorage $storage) {}

    /**
     * Replace the Member's avatar with the uploaded image.
     *
     * @throws ValidationException when the image can't be read
     */
    public function replace(Member $member, UploadedFile $file): void
    {
        $size = @getimagesize($file->getRealPath());
        $source = is_array($size) && $size[0] * $size[1] <= self::MAX_PIXELS
            ? @imagecreatefromstring((string) file_get_contents($file->getRealPath()))
            : false;

        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages(['avatar' => __('members.avatar_unreadable')]);
        }

        $disk = $this->storage->uploadDisk();
        $path = 'avatars/'.Str::lower((string) Str::ulid()).'.webp';
        $this->storage->disk($disk)->put($path, $this->encode($this->square($source)));

        $this->forget($member);
        $member->forceFill(['avatar_disk' => $disk, 'avatar_path' => $path])->save();
    }

    public function remove(Member $member): void
    {
        $this->forget($member);
        $member->forceFill(['avatar_disk' => null, 'avatar_path' => null])->save();
    }

    /**
     * Delete the Member's stored avatar file once the change is committed.
     */
    public function forget(Member $member): void
    {
        $disk = $member->getOriginal('avatar_disk');
        $path = $member->getOriginal('avatar_path');

        if (! is_string($disk) || ! is_string($path)) {
            return;
        }

        DB::afterCommit(function () use ($disk, $path): void {
            rescue(fn () => $this->storage->disk($disk)->delete($path));
        });
    }

    /**
     * The centre square, scaled to SIZE (or kept smaller if the image is).
     */
    private function square(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = max(1, min($side, self::SIZE));

        $avatar = imagecreatetruecolor($target, $target);
        imagealphablending($avatar, false);
        imagesavealpha($avatar, true);
        imagecopyresampled(
            $avatar, $source, 0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $target, $target, $side, $side,
        );

        return $avatar;
    }

    private function encode(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, 85);

        return (string) ob_get_clean();
    }
}
