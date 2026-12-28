<?php

namespace App\Settings;

use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * The favicon and the home screen icons of the installed app. Without a logo they are the
 * built-in ones in public/icons; with one, square PNGs are made from it once
 * per size and kept beside it, so a new logo gets new icons.
 */
class AppIcons
{
    /** The sizes the manifest and the Apple touch icon ask for. */
    public const SIZES = [180, 192, 512];

    /** The logo fills this share of the square, inside the safe zone of maskable icons (80%). */
    private const LOGO_SHARE = 0.7;

    public function __construct(private Branding $branding) {}

    /**
     * @return array<int, array{src: string, sizes: string, type: string, purpose: string}>
     */
    public function forManifest(): array
    {
        if ($this->branding->logoPath() === null) {
            return [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ];
        }

        // The logo sits well inside the square, so the same image works masked.
        return collect([192, 512])
            ->map(fn (int $size): array => ['src' => $this->url($size), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => 'any maskable'])
            ->all();
    }

    /**
     * The favicon made from the logo; null without one, when the built-in
     * favicon in public/ applies.
     */
    public function faviconUrl(): ?string
    {
        return $this->branding->logoPath() === null ? null : $this->url(192);
    }

    public function appleTouchIconUrl(): string
    {
        return $this->branding->logoPath() === null ? '/icons/apple-touch-icon.png' : $this->url(180);
    }

    /**
     * The icon's path on the logo disk, made on first use; null without a logo
     * or when it can't be decoded.
     */
    public function path(int $size): ?string
    {
        $logo = $this->branding->logoPath();

        if ($logo === null || ! in_array($size, self::SIZES, true)) {
            return null;
        }

        $disk = Storage::disk(Branding::LOGO_DISK);
        $path = 'branding/icons/'.substr(sha1($logo), 0, 12)."-{$size}.png";

        if ($disk->exists($path)) {
            return $path;
        }

        $source = @imagecreatefromstring((string) $disk->get($logo));

        if (! $source instanceof GdImage) {
            return null;
        }

        $disk->put($path, $this->render($source, $size));

        return $path;
    }

    /**
     * Remove every icon made from a logo, when the logo changes.
     */
    public function forget(): void
    {
        rescue(fn () => Storage::disk(Branding::LOGO_DISK)->deleteDirectory('branding/icons'));
    }

    private function url(int $size): string
    {
        return route('branding.icon', ['size' => $size, 'v' => substr(sha1((string) $this->branding->logoPath()), 0, 12)], absolute: false);
    }

    /**
     * The logo, scaled to fit, centred on a white square (home screens don't show transparency well).
     */
    private function render(GdImage $source, int $size): string
    {
        $icon = imagecreatetruecolor(max(1, $size), max(1, $size));
        imagefill($icon, 0, 0, (int) imagecolorallocate($icon, 255, 255, 255));

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = $size * self::LOGO_SHARE / max($width, $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        imagealphablending($icon, true);
        imagecopyresampled($icon, $source, intdiv($size - $targetWidth, 2), intdiv($size - $targetHeight, 2), 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagepng($icon);

        return (string) ob_get_clean();
    }
}
