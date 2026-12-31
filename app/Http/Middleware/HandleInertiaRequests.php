<?php

namespace App\Http\Middleware;

use App\Chat\Unread;
use App\Emoji\CustomEmojis;
use App\Models\Category;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Invite;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
use App\Translations\ClientTranslations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => app(Settings::class)->string(Setting::InstanceName),
            'auth' => [
                'member' => $request->user(),
            ],
            'locale' => app()->getLocale(),
            'branding' => fn () => app(Branding::class)->forClient(),
            // Sent once per locale; the client keeps it across visits (see useTranslations).
            'translations' => Inertia::once(fn () => app(ClientTranslations::class)->forLocale(app()->getLocale()))
                ->as('translations.'.app()->getLocale()),
            // The client connects to Reverb through this site's own host (nginx forwards /app),
            // so the public app key is all it needs, and it is read at runtime, not at build time.
            'reverb' => fn () => $request->user() === null ? null : [
                'key' => config('broadcasting.connections.reverb.key'),
            ],
            // How presence behaves in the client (PresenceTracker.vue).
            'presence' => fn () => $request->user() === null ? null : [
                'idleAfterMinutes' => app(Settings::class)->int(Setting::IdleAfterMinutes),
            ],
            // Sent again only after a change; open tabs hear of it live (PresenceTracker.vue).
            'customEmojis' => $request->user() === null ? null : Inertia::once(fn (): array => app(CustomEmojis::class)->forClient())
                ->as('customEmojis.'.app(CustomEmojis::class)->version()),
            'sidebar' => fn () => $this->sidebar($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * The Categories and the Channels the Member may view, for the chat sidebar, in order.
     *
     * @return array{categories: array<int, array{id: int, name: string, channels: array<int, array{id: int, name: string}>}>, unread: object, directConversations: array<int, array{id: int, title: string, participants: array<int, array<string, mixed>>}>, directUnread: object, canStartDirect: bool, directMaxParticipants: int, blockedIds: array<int, int>, mentionables: array{username: string, roleIds: array<int, int>, roleNames: array<int, string>}, canManageChannels: bool, canCreateInvites: bool}|null
     */
    protected function sidebar(?Member $member): ?array
    {
        if ($member === null) {
            return null;
        }

        $canManageChannels = $member->can('manage', Channel::class);

        $categories = Category::query()
            ->ordered()
            ->with(['channels' => fn ($query) => $query->select(['id', 'category_id', 'name']), 'channels.overrides'])
            ->get(['id', 'name'])
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'channels' => $category->channels
                    ->filter(fn (Channel $channel): bool => $member->can('view', $channel))
                    ->map(fn (Channel $channel): array => ['id' => $channel->id, 'name' => $channel->name])
                    ->values()
                    ->all(),
            ])
            // A Category with nothing the Member may see is left out, except for those
            // who manage Channels and need it to add the first Channel.
            ->filter(fn (array $category): bool => $canManageChannels || $category['channels'] !== [])
            ->values()
            ->all();

        $channelIds = collect($categories)->flatMap(fn (array $category): array => array_column($category['channels'], 'id'))->all();

        // Newest activity first, named after the other participants.
        $direct = $member->directConversations()
            ->with('participants')
            ->orderByDesc('last_message_at')
            ->orderByDesc('direct_conversations.id')
            ->get()
            ->map(fn (DirectConversation $conversation): array => [
                'id' => $conversation->id,
                'title' => $conversation->titleFor($member),
                'participants' => $conversation->participants
                    ->reject(fn (Member $participant): bool => $participant->id === $member->id)
                    ->map(fn (Member $participant): array => $participant->only(['id', 'display_name', 'avatar']))
                    ->values()
                    ->all(),
            ])
            ->all();

        return [
            'categories' => $categories,
            // Only Channels with something unread are listed.
            'unread' => (object) app(Unread::class)->counts($member, $channelIds),
            'directConversations' => $direct,
            'directUnread' => (object) app(Unread::class)->directCounts($member, array_column($direct, 'id')),
            'canStartDirect' => $member->can('create', DirectConversation::class),
            'directMaxParticipants' => DirectConversation::MAX_PARTICIPANTS,
            // Whose Messages the client hides.
            'blockedIds' => $member->blocking()->pluck('members.id')->map(fn ($id): int => (int) $id)->all(),
            // To recognise Mentions of oneself in Messages: one's Username and Roles, Everyone included.
            'mentionables' => [
                'username' => $member->username,
                'roleIds' => [...$member->roles->pluck('id')->map(fn ($id): int => (int) $id)->all(), Role::everyone()->id],
                'roleNames' => [...$member->roles->map(fn (Role $role): string => $role->mentionName())->all(), 'everyone'],
            ],
            'canManageChannels' => $canManageChannels,
            'canCreateInvites' => $member->can('create', Invite::class),
        ];
    }
}
