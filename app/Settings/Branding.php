<?php

namespace App\Settings;

use App\Models\Member;
use Illuminate\Support\Facades\Storage;

/**
 * The Instance's look and language: the logo, the accent colour and the default
 * language, all Settings. The chat client, the setup and login pages and the
 * Admin Panel read them from here.
 */
class Branding
{
    /** The languages the app ships translations for. */
    public const LOCALES = ['en', 'de'];

    /** The logo lives on the private local disk, in the backed-up `storage` volume. */
    public const LOGO_DISK = 'local';

    public function __construct(private Settings $settings) {}

    /**
     * Each language in its own name, so everyone finds theirs.
     *
     * @return array<string, string>
     */
    public static function languageNames(): array
    {
        return ['en' => 'English', 'de' => 'Deutsch'];
    }

    public function logoPath(): ?string
    {
        return $this->settings->nullableString(Setting::Logo);
    }

    /**
     * Relative and versioned by the file name, so a new logo gets a new URL and
     * the old one can be cached for good.
     */
    public function logoUrl(): ?string
    {
        $path = $this->logoPath();

        return $path === null ? null : route('branding.logo', ['v' => substr(sha1($path), 0, 12)], absolute: false);
    }

    public function accentColor(): ?string
    {
        $colour = $this->settings->nullableString(Setting::AccentColor);

        return $colour === null ? null : strtolower($colour);
    }

    public function defaultLocale(): string
    {
        $locale = $this->settings->string(Setting::DefaultLanguage);

        return in_array($locale, self::LOCALES, true) ? $locale : 'en';
    }

    /**
     * The Member's own language, else the Instance default.
     */
    public function localeFor(?Member $member): string
    {
        $own = $member?->locale;

        return is_string($own) && in_array($own, self::LOCALES, true) ? $own : $this->defaultLocale();
    }

    /**
     * @return array{logoUrl: string|null, accentColor: string|null}
     */
    public function forClient(): array
    {
        return ['logoUrl' => $this->logoUrl(), 'accentColor' => $this->accentColor()];
    }

    /**
     * CSS custom properties that put the accent colour into the theme (see
     * resources/css/app.css), in light and dark mode, with readable text on it.
     */
    public function themeCss(): ?string
    {
        $colour = $this->accentColor();

        if ($colour === null) {
            return null;
        }

        $text = $this->readableTextOn($colour);
        $vars = "--primary: {$colour}; --primary-foreground: {$text}; --ring: {$colour}; --sidebar-primary: {$colour}; --sidebar-primary-foreground: {$text};";

        return ":root, .dark { {$vars} }";
    }

    /**
     * Black or white, whichever contrasts more with the colour (WCAG relative luminance).
     */
    public function readableTextOn(string $hex): string
    {
        [$r, $g, $b] = array_map(
            function (string $pair): float {
                $channel = hexdec($pair) / 255;

                return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            },
            str_split(ltrim($hex, '#'), 2),
        );
        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // Contrast with white (1.05 / (L + 0.05)) against contrast with black ((L + 0.05) / 0.05).
        return 1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.05 ? '#ffffff' : '#000000';
    }

    public function deleteLogoFile(?string $path): void
    {
        if ($path !== null) {
            rescue(fn () => Storage::disk(self::LOGO_DISK)->delete($path));
        }
    }
}
