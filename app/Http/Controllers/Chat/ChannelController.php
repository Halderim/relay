<?php

namespace App\Http\Controllers\Chat;

use App\Access\ChannelOverrides;
use App\Access\Permission;
use App\Chat\ConversationPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreChannelRequest;
use App\Http\Requests\Chat\UpdateChannelRequest;
use App\Models\Category;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChannelController extends Controller
{
    /**
     * Messages per history page.
     */
    public const int HISTORY_PAGE_SIZE = 50;

    /**
     * The chat home: the first Channel in the sidebar the Member may view, or an
     * empty state while there is none.
     */
    public function home(): Response|RedirectResponse
    {
        $channel = Channel::firstInSidebar(fn (Channel $channel): bool => Gate::allows('view', $channel));

        if ($channel !== null) {
            return to_route('channels.show', $channel);
        }

        return Inertia::render('Dashboard');
    }

    public function show(Request $request, Channel $channel, ConversationPage $page): Response
    {
        Gate::authorize('view', $channel);

        /** @var Member $member */
        $member = $request->user();

        return Inertia::render('channels/Show', [
            ...$page->props($channel, $member, $request->integer('message') ?: null),
            'channel' => $channel->only(['id', 'name', 'description']),
            'canManage' => Gate::allows('update', $channel),
        ]);
    }

    public function store(StoreChannelRequest $request): RedirectResponse
    {
        $channel = Channel::createLast(
            Category::query()->findOrFail($request->integer('category_id')),
            $request->string('name')->toString(),
            $request->filled('description') ? $request->string('description')->toString() : null,
        );

        return to_route('channels.show', $channel);
    }

    /**
     * The Channel's settings: name, description and Category, Channel Overrides, deletion.
     */
    public function settings(Request $request, Channel $channel, ChannelOverrides $overrides): Response
    {
        Gate::authorize('update', $channel);

        /** @var Member $member */
        $member = $request->user();
        $current = $channel->overrides()->get()->keyBy('role_id');
        $roles = Role::query()->orderByDesc('rank')->get();

        return Inertia::render('channels/Settings', [
            // Which conversation the page is about, as on the Channel itself.
            'conversation' => $channel->reference(),
            'channel' => $channel->only(['id', 'name', 'description', 'category_id']),
            'categories' => Category::query()->ordered()->get(['id', 'name']),
            'permissions' => array_map(fn (Permission $permission): array => [
                'value' => $permission->value,
                'label' => $permission->label(),
            ], Permission::channelScoped()),
            'editablePermissions' => array_map(
                fn (Permission $permission): string => $permission->value,
                $overrides->editablePermissions($member, $channel),
            ),
            // Everyone last, as the baseline below every other Role.
            'roles' => $roles->sortBy(fn (Role $role): int => $role->isEveryone() ? 1 : 0)->values()->map(function (Role $role) use ($current, $member, $overrides): array {
                /** @var ChannelOverride|null $override */
                $override = $current->get($role->id);

                return [
                    'id' => $role->id,
                    'name' => $role->isEveryone() ? __('access.everyone_permissions') : $role->name,
                    'isEveryone' => $role->isEveryone(),
                    'editable' => $overrides->mayEdit($member, $role),
                    'allow' => $override->allow ?? [],
                    'deny' => $override->deny ?? [],
                ];
            }),
        ]);
    }

    public function update(UpdateChannelRequest $request, Channel $channel): RedirectResponse
    {
        $channel->update([
            'name' => $request->string('name')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
        ]);
        $channel->moveTo(Category::query()->findOrFail($request->integer('category_id')));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('chat.channel_saved')]);

        return back();
    }

    public function move(Request $request, Channel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $channel->move($request->string('direction')->toString());

        return back();
    }

    /**
     * Deleting a Channel deletes its Messages for good (ADR 0004).
     */
    public function destroy(Channel $channel): RedirectResponse
    {
        Gate::authorize('update', $channel);

        $channel->delete();

        return to_route('dashboard');
    }
}
