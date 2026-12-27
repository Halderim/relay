<?php

namespace App\Http\Controllers\Chat;

use App\Access\ChannelOverrides;
use App\Access\Permission;
use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ChannelOverrideController extends Controller
{
    /**
     * Replace the Channel Override of one Role; allow and deny both empty remove it.
     */
    public function update(Request $request, Channel $channel, Role $role, ChannelOverrides $overrides): RedirectResponse
    {
        Gate::authorize('update', $channel);

        $scoped = array_map(fn (Permission $permission): string => $permission->value, Permission::channelScoped());

        /** @var array{allow?: array<int, string>, deny?: array<int, string>} $input */
        $input = $request->validate([
            'allow' => ['array'],
            'allow.*' => ['string', 'distinct', Rule::in($scoped)],
            'deny' => ['array'],
            'deny.*' => ['string', 'distinct', Rule::in($scoped), Rule::notIn($request->array('allow'))],
        ]);

        /** @var Member $member */
        $member = $request->user();

        $overrides->set($member, $channel, $role, array_values($input['allow'] ?? []), array_values($input['deny'] ?? []));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('chat.overrides.saved', ['role' => $role->isEveryone() ? __('access.everyone_permissions') : $role->name])]);

        return back();
    }
}
