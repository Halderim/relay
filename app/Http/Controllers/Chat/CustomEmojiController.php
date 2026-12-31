<?php

namespace App\Http\Controllers\Chat;

use App\Attachments\AttachmentStorage;
use App\Http\Controllers\Controller;
use App\Models\CustomEmoji;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the images of Custom Emojis to signed-in Members. The URL names the
 * file, so the browser can keep it for good.
 */
class CustomEmojiController extends Controller
{
    public function __construct(private readonly AttachmentStorage $storage) {}

    public function show(CustomEmoji $emoji, string $version): StreamedResponse
    {
        return $this->serve($emoji, $version, $emoji->path, $emoji->mime);
    }

    /**
     * The first frame of an animated one.
     */
    public function still(CustomEmoji $emoji, string $version): StreamedResponse
    {
        return $this->serve($emoji, $version, $emoji->still_path, 'image/webp');
    }

    private function serve(CustomEmoji $emoji, string $version, ?string $path, string $mime): StreamedResponse
    {
        abort_if($path === null || $version !== $emoji->version(), 404);

        return $this->storage->disk($emoji->disk)->response($path, basename($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ], 'inline');
    }
}
