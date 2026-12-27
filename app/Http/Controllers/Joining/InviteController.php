<?php

namespace App\Http\Controllers\Joining;

use App\Http\Controllers\Controller;
use App\Joining\InviteState;
use App\Models\Invite;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Invites a Member created: listing, creating and revoking them.
 */
class InviteController extends Controller
{
    /** Offered lifetimes in minutes: 30 minutes to 7 days. */
    public const EXPIRY_OPTIONS = [30, 60, 360, 720, 1440, 10080];

    public const MAX_USES_OPTIONS = [1, 5, 10, 25, 50, 100];

    /** The most recent Invites listed; older ones still work but aren't shown. */
    private const LISTED = 100;

    public function index(Request $request): Response
    {
        /** @var Member $member */
        $member = $request->user();

        return Inertia::render('invites/Index', [
            'invites' => Invite::query()
                ->createdBy($member)
                ->latest('id')
                ->limit(self::LISTED)
                ->get()
                ->map(fn (Invite $invite): array => [
                    'id' => $invite->id,
                    'url' => $invite->url(),
                    'uses' => $invite->uses,
                    'max_uses' => $invite->max_uses,
                    'expires_at' => $invite->expires_at?->toIso8601String(),
                    'created_at' => $invite->created_at?->toIso8601String(),
                    'state' => $invite->state()->value,
                    'stateLabel' => $invite->state() === InviteState::Usable ? __('joining.invite_states.active') : $invite->state()->message(),
                ]),
            'canCreate' => Gate::allows('create', Invite::class),
            'expiryOptions' => array_map(fn (int $minutes): array => [
                'value' => $minutes,
                'label' => match (true) {
                    $minutes % 1440 === 0 => trans_choice('joining.days', intdiv($minutes, 1440)),
                    $minutes % 60 === 0 => trans_choice('joining.hours', intdiv($minutes, 60)),
                    default => __('joining.minutes', ['count' => $minutes]),
                },
            ], self::EXPIRY_OPTIONS),
            'maxUsesOptions' => self::MAX_USES_OPTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Invite::class);

        $validated = $request->validate([
            'expires_in' => ['nullable', 'integer', Rule::in(self::EXPIRY_OPTIONS)],
            'max_uses' => ['nullable', 'integer', Rule::in(self::MAX_USES_OPTIONS)],
        ]);

        /** @var Member $member */
        $member = $request->user();

        $invite = new Invite([
            'expires_at' => isset($validated['expires_in']) ? now()->addMinutes((int) $validated['expires_in']) : null,
            'max_uses' => $validated['max_uses'] ?? null,
        ]);
        $invite->creator()->associate($member)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('joining.invite_created')]);

        return back();
    }

    public function destroy(Invite $invite): RedirectResponse
    {
        Gate::authorize('revoke', $invite);

        $invite->revoke();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('joining.invite_revoked')]);

        return back();
    }
}
