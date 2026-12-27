<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Members\AccountDeletion;
use App\Members\DataExportStatus;
use App\Models\DataExport;
use App\Models\Member;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, Settings $settings): Response
    {
        /** @var Member $member */
        $member = $request->user();
        $export = DataExport::query()->where('member_id', $member->id)->latest('id')->first();

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => true,
            'status' => $request->session()->get('status'),
            // The Owner hands over ownership before they can delete their account.
            'isOwner' => $member->isOwner(),
            'dataExport' => $export === null ? null : [
                'status' => $export->status,
                'url' => $export->status === DataExportStatus::Ready ? $export->downloadUrl() : null,
                'expires_at' => $export->expiresAt()?->toIso8601String(),
            ],
            'exportKeepDays' => DataExport::keepDays(),
            'avatarMaxSize' => $settings->int(Setting::AvatarMaxSize),
            'languages' => Branding::languageNames(),
            'defaultLanguage' => app(Branding::class)->defaultLocale(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, AccountDeletion $deletion): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();

        if ($member->isOwner()) {
            throw ValidationException::withMessages(['account' => __('members.deletion.owner_first')]);
        }

        Auth::logout();

        // Keeping the Messages under the Deleted Member is the default.
        $deletion->delete($member, keepMessages: ! $request->boolean('delete_messages'));

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
