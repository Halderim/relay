<?php

namespace App\Http\Controllers\Chat;

use App\Access\ChannelOverrides;
use App\Access\Permission;
use App\Chat\Unread;
use App\Events\MemberTyping;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\StoreChannelRequest;
use App\Http\Requests\Chat\UpdateChannelRequest;
use App\Http\Resources\MessageResource;
use App\Models\Category;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use App\Settings\Setting;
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

    public function show(Request $request, Channel $channel, Unread $unread, Settings $settings): Response
    {
        Gate::authorize('view', $channel);

        /** @var Member $member */
        $member = $request->user();

        // Where the Member had read up to, for the "new" divider; opening the
        // Channel then counts as reading all of it.
        $lastRead = $unread->lastRead($member, $channel);
        $newest = (int) $channel->messages()->max('id');
        if ($newest > 0) {
            $unread->markRead($member, $channel, $newest);
        }

        return Inertia::render('channels/Show', [
            'lastReadId' => $lastRead,
            'channel' => $channel->only(['id', 'name', 'description']),
            'canPost' => Gate::allows('post', $channel),
            'canManage' => Gate::allows('update', $channel),
            'canReact' => Gate::allows('react', $channel),
            'canAttach' => Gate::allows('attach', $channel),
            // Everyone who can see the Channel, for the member list; who is online comes live.
            'members' => fn () => $unread->viewers($channel)
                ->sortBy(fn (Member $viewer): string => mb_strtolower($viewer->display_name))
                ->map(fn (Member $viewer): array => $viewer->only(['id', 'username', 'display_name', 'avatar']))
                ->values()
                ->all(),
            // The limits uploads are checked against, so the client can tell before sending.
            'attachmentRules' => [
                'maxSize' => $settings->int(Setting::AttachmentMaxSize) * 1024 * 1024,
                'maxFiles' => $settings->int(Setting::AttachmentMaxFiles),
                'types' => $settings->attachmentTypes(),
            ],
            // Newest first. The client shows each page reversed, and older pages
            // are appended as the Member scrolls up (InfiniteScroll in reverse mode).
            'messages' => Inertia::scroll(fn () => MessageResource::collection(
                $channel->messages()
                    ->with(Message::displayRelations())
                    ->orderByDesc('id')
                    ->cursorPaginate(self::HISTORY_PAGE_SIZE)
            )),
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

    /**
     * The Member is typing in the Channel; the others' clients show it for a few seconds.
     */
    public function typing(Request $request, Channel $channel): \Illuminate\Http\Response
    {
        Gate::authorize('view', $channel);
        Gate::authorize('post', $channel);

        /** @var Member $member */
        $member = $request->user();
        MessageController::broadcast(new MemberTyping($channel->id, $member));

        return response()->noContent();
    }

    /**
     * The Member read the open Channel up to a Message, such as one that arrived live.
     */
    public function read(Request $request, Channel $channel, Unread $unread): \Illuminate\Http\Response
    {
        Gate::authorize('view', $channel);

        $request->validate(['message_id' => ['required', 'integer', Rule::exists('messages', 'id')->where('channel_id', $channel->id)]]);

        /** @var Member $member */
        $member = $request->user();
        $unread->markRead($member, $channel, $request->integer('message_id'));

        return response()->noContent();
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
