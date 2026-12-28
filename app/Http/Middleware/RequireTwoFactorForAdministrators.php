<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With the require-2FA Setting on, a Member with Admin Panel access who hasn't
 * confirmed two-factor authentication is sent to set it up before entering.
 * Runs after the panel's own authentication and access check.
 */
class RequireTwoFactorForAdministrators
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        if ($member instanceof Member && self::mustSetUp($member, $this->settings)) {
            return redirect()->route('security.edit');
        }

        return $next($request);
    }

    /**
     * Whether the Member has to set up two-factor authentication to use the Admin Panel.
     */
    public static function mustSetUp(Member $member, Settings $settings): bool
    {
        return $settings->bool(Setting::RequireAdminTwoFactor)
            && $member->two_factor_confirmed_at === null
            && $member->canAccessPanel(filament()->getPanel('admin'));
    }
}
