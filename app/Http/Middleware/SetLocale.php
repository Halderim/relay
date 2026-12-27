<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Settings\Branding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language of the request: the signed-in Member's own choice, else the
 * Instance's default language. Guests (setup, login) get the default.
 */
class SetLocale
{
    public function __construct(private Branding $branding) {}

    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        app()->setLocale($this->branding->localeFor($member instanceof Member ? $member : null));

        return $next($request);
    }
}
