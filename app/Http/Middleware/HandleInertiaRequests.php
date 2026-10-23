<?php

namespace App\Http\Middleware;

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
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
