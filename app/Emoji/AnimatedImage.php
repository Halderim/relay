<?php

namespace App\Emoji;

use GdImage;

/**
 * Tells animated GIF, PNG and WebP files from still ones, and reads their first
 * frame. Every length comes from the file, so nothing is trusted to be there.
 */
final class AnimatedImage
{
    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    public static function isAnimated(string $contents): bool
    {
        return match (true) {
            str_starts_with($contents, 'GIF8') => self::gifHasSeveralFrames($contents),
            str_starts_with($contents, self::PNG_SIGNATURE) => self::pngHasAnimation($contents),
            self::isWebp($contents) => self::webpFrame($contents) !== null,
            default => false,
        };
    }

    /**
     * GD reads the first frame of a GIF or PNG by itself, but refuses an
     * animated WebP. There the frame is taken out as a WebP of its own.
     */
    public static function firstFrame(string $contents): GdImage|false
    {
        if (! self::isWebp($contents)) {
            return @imagecreatefromstring($contents);
        }

        $frame = self::webpFrame($contents);
        $size = @getimagesizefromstring($contents);
        $image = $frame === null ? false : @imagecreatefromstring($frame['webp']);

        if ($frame === null || ! is_array($size) || ! $image instanceof GdImage) {
            return false;
        }

        // A frame may cover only a part of the picture; the rest is transparent.
        $canvas = imagecreatetruecolor(max(1, $size[0]), max(1, $size[1]));
        imagealphablending($canvas, false);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopy($canvas, $image, $frame['x'], $frame['y'], 0, 0, imagesx($image), imagesy($image));

        return $canvas;
    }

    private static function isWebp(string $contents): bool
    {
        return str_starts_with($contents, 'RIFF') && substr($contents, 8, 4) === 'WEBP';
    }

    private static function gifHasSeveralFrames(string $gif): bool
    {
        $length = strlen($gif);

        if ($length < 13) {
            return false;
        }

        $offset = 13 + self::gifColorTableSize(ord($gif[10]));
        $frames = 0;

        while ($offset < $length) {
            $block = ord($gif[$offset]);

            if ($block === 0x21) {
                // An extension: its label, then data.
                $offset += 2;
            } elseif ($block === 0x2C && $offset + 9 < $length) {
                if (++$frames > 1) {
                    return true;
                }

                // A frame: its descriptor, colour table and code size, then data.
                $offset += 11 + self::gifColorTableSize(ord($gif[$offset + 9]));
            } else {
                return false;
            }

            // Data comes in blocks led by their length, up to an empty one.
            while ($offset < $length && ($size = ord($gif[$offset])) > 0) {
                $offset += $size + 1;
            }

            $offset++;
        }

        return false;
    }

    private static function gifColorTableSize(int $flags): int
    {
        return ($flags & 0x80) !== 0 ? 3 * 2 ** (($flags & 0x07) + 1) : 0;
    }

    private static function pngHasAnimation(string $png): bool
    {
        $offset = strlen(self::PNG_SIGNATURE);

        while ($offset + 8 <= strlen($png)) {
            $type = substr($png, $offset + 4, 4);

            // The animation is announced before the image data, or not at all.
            if ($type === 'acTL' || $type === 'IDAT') {
                return $type === 'acTL';
            }

            $offset += 12 + self::integer('N', substr($png, $offset, 4));
        }

        return false;
    }

    /**
     * The first frame of an animated WebP and where it goes, or null for a still one.
     *
     * @return array{x: int, y: int, webp: string}|null
     */
    private static function webpFrame(string $webp): ?array
    {
        foreach (self::webpChunks($webp, 12) as [$type, $data]) {
            // Position and size of the frame, its duration and flags take 16 bytes.
            if ($type !== 'ANMF' || strlen($data) <= 16) {
                continue;
            }

            $image = '';
            $hasAlpha = false;

            foreach (self::webpChunks($data, 16) as [$part, $content]) {
                if (in_array($part, ['ALPH', 'VP8 ', 'VP8L'], true)) {
                    $image .= self::webpChunk($part, $content);
                    $hasAlpha = $hasAlpha || $part === 'ALPH';
                }
            }

            if ($hasAlpha) {
                // Separate transparency needs the extended header, with the frame's own size.
                $image = self::webpChunk('VP8X', "\x10\0\0\0".substr($data, 6, 6)).$image;
            }

            return [
                // Stored halved, in 24 bits.
                'x' => 2 * self::integer('V', substr($data, 0, 3)."\0"),
                'y' => 2 * self::integer('V', substr($data, 3, 3)."\0"),
                'webp' => 'RIFF'.pack('V', strlen($image) + 4).'WEBP'.$image,
            ];
        }

        return null;
    }

    /**
     * @return iterable<array{string, string}> type and data
     */
    private static function webpChunks(string $data, int $offset): iterable
    {
        while ($offset + 8 <= strlen($data)) {
            $size = self::integer('V', substr($data, $offset + 4, 4));

            yield [substr($data, $offset, 4), substr($data, $offset + 8, $size)];

            // Padded to an even length.
            $offset += 8 + $size + $size % 2;
        }
    }

    private static function webpChunk(string $type, string $data): string
    {
        return $type.pack('V', strlen($data)).$data.(strlen($data) % 2 === 1 ? "\0" : '');
    }

    /**
     * An unsigned 32-bit number, in the byte order pack() calls N or V.
     */
    private static function integer(string $format, string $bytes): int
    {
        /** @var array{1: int} $value */
        $value = unpack($format, $bytes);

        return $value[1];
    }
}
