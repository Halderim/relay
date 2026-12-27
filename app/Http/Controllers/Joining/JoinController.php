<?php

namespace App\Http\Controllers\Joining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Joining\RegisterRequest;
use App\Joining\InviteState;
use App\Joining\Joining;
use App\Joining\JoinPolicy;
use App\Models\Invite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registering through an Invite, and submitting a Join Request under Approval.
 */
class JoinController extends Controller
{
    /**
     * Without an Invite: registration under Open, the Join Request form under
     * Approval, and a note that the Instance is invite-only otherwise.
     */
    public function show(Joining $joining): Response
    {
        return Inertia::render('join/Join', [
            'mode' => match ($joining->policy()) {
                JoinPolicy::Open => 'open',
                JoinPolicy::Approval => 'request',
                JoinPolicy::InviteOnly => 'closed',
            },
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(RegisterRequest $request, Joining $joining): RedirectResponse
    {
        if ($joining->policy() === JoinPolicy::Open) {
            $member = $joining->registerOpenly($request->account());

            Auth::login($member);
            $request->session()->regenerate();

            return to_route('verification.notice');
        }

        $joining->requestToJoin($request->account());

        return to_route('login')->with('status', __('joining.request_sent'));
    }

    /**
     * The registration form of an Invite, or why the Invite cannot be used.
     */
    public function invite(string $code): Response
    {
        $state = Invite::query()->where('code', $code)->first()?->state();

        return Inertia::render('join/Join', [
            'mode' => $state === InviteState::Usable ? 'invite' : 'invalid',
            'code' => $code,
            'reason' => match ($state) {
                null => __('joining.invite_unknown'),
                InviteState::Usable => null,
                default => $state->message(),
            },
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function acceptInvite(RegisterRequest $request, string $code, Joining $joining): RedirectResponse
    {
        $member = $joining->registerWithInvite($code, $request->account());

        Auth::login($member);
        $request->session()->regenerate();

        return to_route('dashboard');
    }
}
