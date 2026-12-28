<?php

namespace App\Http\Controllers;

use App\Settings\AppIcons;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManifestController extends Controller
{
    /** The built-in theme's primary colour (resources/css/app.css). */
    public const DEFAULT_THEME_COLOR = '#171717';

    /**
     * The web app manifest, which makes the chat installable to a home screen.
     * It has no service worker and works only online (ticket 22).
     */
    public function manifest(Settings $settings, Branding $branding, AppIcons $icons): JsonResponse
    {
        $name = $settings->string(Setting::InstanceName);

        return response()->json([
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
            'lang' => $branding->defaultLocale(),
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $branding->accentColor() ?? self::DEFAULT_THEME_COLOR,
            'icons' => $icons->forManifest(),
        ], headers: [
            'Content-Type' => 'application/manifest+json',
            // The name, colour and icons are Settings and can change at any time.
            'Cache-Control' => 'no-cache',
        ], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * A home screen icon made from the logo; the URL changes with the logo.
     */
    public function icon(AppIcons $icons, int $size): StreamedResponse
    {
        $path = $icons->path($size);

        abort_if($path === null, 404);

        return Storage::disk(Branding::LOGO_DISK)->response($path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
