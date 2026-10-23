<?php

namespace App\Http\Middleware;

use App\Setup\Setup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every request to Setup until it has been completed.
 */
class RedirectToSetup
{
    public function __construct(private Setup $setup) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('setup', 'setup.*') && ! $this->setup->isComplete()) {
            return redirect()->route('setup');
        }

        return $next($request);
    }
}
