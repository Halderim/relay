<?php

namespace App\Http\Middleware;

use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A Banned Member's session ends with their next request, whatever session
 * driver is in use and however they logged in (password, passkey or "remember me").
 */
class LogOutBannedMembers
{
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        if ($member instanceof Member && $member->isBanned()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 403, __('moderation.banned'));

            return redirect()->route('login')->withErrors(['email' => __('moderation.banned')]);
        }

        return $next($request);
    }
}
