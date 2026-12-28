<?php

namespace App\Http\Controllers\Chat;

use App\Attachments\Attachments;
use App\Attachments\AttachmentStorage;
use App\Chat\Conversation;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /**
     * Serve the file. The route is signed and short-lived; the viewer must also
     * still be able to see the Message, so a leaked link only works for those who
     * could open it anyway, and only for a while.
     */
    public function show(Request $request, Attachment $attachment, AttachmentStorage $storage): StreamedResponse
    {
        Gate::authorize('view', $attachment->message->conversation());

        $thumbnail = $request->boolean('thumbnail') && $attachment->thumbnail_path !== null;
        $inline = $thumbnail || $attachment->isImage();
        $path = $thumbnail ? (string) $attachment->thumbnail_path : $attachment->path;

        return $storage->disk($attachment->disk)->response($path, $attachment->name, [
            // Only safe raster images are shown inline with their type; everything
            // else is a download the browser must not interpret.
            'Content-Type' => $inline ? ($thumbnail ? $this->thumbnailType($path) : $attachment->mime_type) : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age='.(Attachments::URL_LIFETIME_MINUTES * 60),
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * Fresh signed URLs for a Message's Attachments, once those on the page have expired.
     */
    public function index(Conversation $conversation, Message $message): JsonResponse
    {
        Gate::authorize('view', $conversation);

        return response()->json([
            'attachments' => AttachmentResource::collection($message->attachments)->resolve(),
        ]);
    }

    private function thumbnailType(string $path): string
    {
        return str_ends_with($path, '.webp') ? 'image/webp' : 'image/png';
    }
}
