<?php

namespace App\Http\Middleware;

use App\Mail\MailSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password reset by email only exists while SMTP is configured. Without it, an
 * Administrator resets passwords in the Admin Panel instead.
 */
class EnsurePasswordResetIsAvailable
{
    /** Fortify's password reset routes. */
    private const ROUTES = ['password.request', 'password.email', 'password.reset', 'password.update'];

    public function __construct(private readonly MailSettings $mail) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::ROUTES) && ! $this->mail->isConfigured()) {
            abort(404);
        }

        return $next($request);
    }
}
