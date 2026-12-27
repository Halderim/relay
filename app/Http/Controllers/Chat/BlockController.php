<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Blocking is personal: anyone may Block anyone but themselves, whatever their
 * rank. A Block stops the other from starting Direct Conversations with the
 * blocker and hides their Messages from the blocker.
 */
class BlockController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var Member $member */
        $member = $request->user();

        return Inertia::render('settings/Blocked', [
            'blocked' => $member->blocking()
                ->orderBy('display_name')
                ->get()
                ->map(fn (Member $blocked): array => $blocked->only(['id', 'username', 'display_name', 'avatar']))
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request, Member $member): RedirectResponse
    {
        /** @var Member $blocker */
        $blocker = $request->user();
        abort_if($blocker->id === $member->id, 422, __('blocking.not_yourself'));

        $blocker->blocking()->syncWithoutDetaching([$member->id => ['created_at' => now()]]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('blocking.blocked', ['member' => $member->display_name])]);

        return back();
    }

    public function destroy(Request $request, Member $member): RedirectResponse
    {
        /** @var Member $blocker */
        $blocker = $request->user();
        $blocker->blocking()->detach($member->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('blocking.unblocked', ['member' => $member->display_name])]);

        return back();
    }
}
