<?php

namespace App\Http\Controllers\Settings;

use App\Attachments\AttachmentStorage;
use App\Http\Controllers\Controller;
use App\Members\Avatars;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AvatarController extends Controller
{
    /** Uploads larger than this are refused before decoding; the stored avatar is far smaller. */
    private const MAX_UPLOAD_KB = 5 * 1024;

    public function update(Request $request, Avatars $avatars): RedirectResponse
    {
        $request->validate([
            // Raster formats only: an SVG could carry scripts.
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.self::MAX_UPLOAD_KB],
        ], attributes: ['avatar' => __('members.avatar')]);

        /** @var Member $member */
        $member = $request->user();
        $avatars->replace($member, $request->file('avatar'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('members.avatar_updated')]);

        return to_route('profile.edit');
    }

    public function destroy(Request $request, Avatars $avatars): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();
        $avatars->remove($member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('members.avatar_removed')]);

        return to_route('profile.edit');
    }

    /**
     * Serve an avatar to signed-in Members. The URL names the file, so a new
     * avatar gets a new URL and the old one can be cached for good.
     */
    public function show(Member $member, string $version, AttachmentStorage $storage): StreamedResponse
    {
        abort_if($member->avatar_path === null || $member->avatar_disk === null || $version !== $member->avatarVersion(), 404);

        return $storage->disk($member->avatar_disk)->response($member->avatar_path, 'avatar.webp', [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ], 'inline');
    }
}
