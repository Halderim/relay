<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Admin Panel is not an Inertia app (ADR 0002). When an Inertia request is redirected
 * into it, the client would render the Filament page inside a modal, so turn the redirect
 * into a full page visit instead.
 */
class LeaveInertiaForAdminPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->header('X-Inertia')
            && $response instanceof RedirectResponse
            && $this->pointsIntoAdminPanel($response->getTargetUrl())) {
            return Inertia::location($response->getTargetUrl());
        }

        return $response;
    }

    private function pointsIntoAdminPanel(string $url): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $panelPath = trim(Filament::getPanel('admin')->getPath(), '/');

        return $path === $panelPath || str_starts_with($path, $panelPath.'/');
    }
}
