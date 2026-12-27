<?php

namespace App\Http\Middleware;

use App\Models\Category;
use App\Models\Channel;
use App\Models\Invite;
use App\Models\Member;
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
            // Sent once per locale; the client keeps it across visits (see useTranslations).
            'translations' => Inertia::once(fn () => app(ClientTranslations::class)->forLocale(app()->getLocale()))
                ->as('translations.'.app()->getLocale()),
            // The client connects to Reverb through this site's own host (nginx forwards /app),
            // so the public app key is all it needs, and it is read at runtime, not at build time.
            'reverb' => fn () => $request->user() === null ? null : [
                'key' => config('broadcasting.connections.reverb.key'),
            ],
            'sidebar' => fn () => $this->sidebar($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * The Categories and the Channels the Member may view, for the chat sidebar, in order.
     *
     * @return array{categories: array<int, array{id: int, name: string, channels: array<int, array{id: int, name: string}>}>, canManageChannels: bool, canCreateInvites: bool}|null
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

        return [
            'categories' => $categories,
            'canManageChannels' => $canManageChannels,
            'canCreateInvites' => $member->can('create', Invite::class),
        ];
    }
}
