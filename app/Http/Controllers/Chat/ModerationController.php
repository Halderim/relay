<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Moderation\Moderation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Timeouts and Bans from the chat client. Lifting them is in the Admin Panel.
 */
class ModerationController extends Controller
{
    public function timeout(Request $request, Member $member, Moderation $moderation): RedirectResponse
    {
        Gate::authorize('timeout', $member);

        $request->validate([
            'until' => ['required', 'date', 'after:now'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var Member $moderator */
        $moderator = $request->user();
        $until = Carbon::parse($request->string('until')->toString());
        $moderation->timeout($moderator, $member, $until, $request->input('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('moderation.timed_out', ['member' => $member->display_name])]);

        return back();
    }

    public function ban(Request $request, Member $member, Moderation $moderation): RedirectResponse
    {
        Gate::authorize('ban', $member);

        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        /** @var Member $moderator */
        $moderator = $request->user();
        $moderation->ban($moderator, $member, $request->input('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('moderation.banned_member', ['member' => $member->display_name])]);

        return back();
    }
}
