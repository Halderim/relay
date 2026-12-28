<?php

namespace App\Http\Middleware;

use App\Setup\Setup;
use App\Setup\SetupAlreadyCompleted;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks the Setup routes for good once Setup has been completed.
 */
class EnsureSetupIsPending
{
    public function __construct(private Setup $setup) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->setup->isComplete()) {
            throw new SetupAlreadyCompleted;
        }

        return $next($request);
    }
}
