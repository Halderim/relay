<?php

namespace App\Emoji;

use App\Members\Avatars;
use GdImage;

/**
 * An uploaded image made ready to be stored as a Custom Emoji. A still one is
 * scaled down and encoded anew. An animated one is kept as it is, because GD
 * would only keep its first frame, which is stored beside it.
 */
final readonly class EmojiImage
{
    /** Pixels per side a still image is scaled down to. */
    public const SIZE = 128;

    /** Pixels per side an animated image may have, as it isn't scaled down. */
    public const MAX_ANIMATED_SIZE = 512;

    private const TYPES = [
        IMAGETYPE_PNG => ['image/png', 'png'],
        IMAGETYPE_GIF => ['image/gif', 'gif'],
        IMAGETYPE_WEBP => ['image/webp', 'webp'],
    ];

    /**
     * @param  string|null  $still  the first frame as WebP, only for an animated image
     */
    private function __construct(
        public string $contents,
        public string $mime,
        public string $extension,
        public int $width,
        public int $height,
        public ?string $still,
    ) {}

    /**
     * @throws InvalidEmojiImage
     */
    public static function fromUpload(string $contents): self
    {
        // By content, whatever the file is called. No SVG: it could carry scripts.
        $info = @getimagesizefromstring($contents);
        $type = is_array($info) ? (self::TYPES[$info[2]] ?? null) : null;

        if (! is_array($info) || $type === null) {
            throw new InvalidEmojiImage(__('emojis.wrong_type'));
        }

        [$width, $height] = $info;
        $animated = AnimatedImage::isAnimated($contents);

        if ($animated && max($width, $height) > self::MAX_ANIMATED_SIZE) {
            throw new InvalidEmojiImage(__('emojis.animation_too_large', ['max' => self::MAX_ANIMATED_SIZE]));
        }

        // Larger images aren't decoded, to bound memory (see docker/php.ini).
        $image = $width * $height <= Avatars::MAX_PIXELS
            ? ($animated ? AnimatedImage::firstFrame($contents) : @imagecreatefromstring($contents))
            : false;

        if (! $image instanceof GdImage) {
            throw new InvalidEmojiImage(__('emojis.unreadable'));
        }

        $still = self::scaleDown($image);

        return $animated
            ? new self($contents, $type[0], $type[1], $width, $height, self::encode($still))
            : new self(self::encode($still), 'image/webp', 'webp', imagesx($still), imagesy($still), null);
    }

    /**
     * Fitted into SIZE by SIZE with its proportions kept; a smaller one keeps its size.
     */
    private static function scaleDown(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::SIZE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $image = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $image;
    }

    private static function encode(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, 90);

        return (string) ob_get_clean();
    }
}
