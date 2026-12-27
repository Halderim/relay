<?php

namespace App\Http\Controllers;

use App\Settings\Branding;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    /**
     * The logo, for everyone: the setup and login pages show it to guests. The
     * URL changes with the file (Branding::logoUrl()), so it is cached for good.
     */
    public function logo(Branding $branding): StreamedResponse
    {
        $path = $branding->logoPath();
        $disk = Storage::disk(Branding::LOGO_DISK);

        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
