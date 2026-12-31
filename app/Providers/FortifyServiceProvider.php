<?php

namespace App\Providers;

use App\Actions\Fortify\ResetMemberPassword;
use App\Mail\MailSettings;
use App\Models\JoinRequest;
use App\Models\Member;
use App\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetMemberPassword::class);
        Fortify::authenticateUsing($this->authenticate(...));
    }

    /**
     * Log in a Member by email and password. An applicant whose Join Request is
     * still waiting, or was rejected, learns that instead of a generic failure, but
     * only with the right password, so the form reveals nothing about others.
     *
     * @throws ValidationException
     */
    private function authenticate(Request $request): ?Member
    {
        $email = (string) $request->input(Fortify::username());
        $password = (string) $request->input('password');

        $member = Member::query()->where('email', $email)->first();

        if ($member !== null) {
            if (! Hash::check($password, $member->password)) {
                return null;
            }

            // Like a pending Join Request: told only with the right password.
            if ($member->isBanned()) {
                throw ValidationException::withMessages([Fortify::username() => __('moderation.banned')]);
            }

            return $member;
        }

        // A rejected request has no password left (ADR 0004), so only a pending one can be told apart.
        $joinRequest = JoinRequest::query()->pending()->where('email', $email)->first();

        if ($joinRequest !== null && Hash::check($password, (string) $joinRequest->password)) {
            throw ValidationException::withMessages([Fortify::username() => __('joining.request_pending')]);
        }

        return null;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()) && app(MailSettings::class)->isConfigured(),
            'joinPolicy' => app(Settings::class)->joinPolicy()->value,
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // By account, so that other spellings of an email address the database
        // takes for the same one don't get attempts of their own.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request)));

        // Joining and Invites: fixed limits, not Settings (spec, "Rate limits").
        RateLimiter::for('join', fn (Request $request) => [
            Limit::perMinute(5)->by('join|'.$request->ip()),
            Limit::perHour(20)->by('join|'.$request->ip()),
        ]);

        // Opening Invite links, so codes can't be guessed by trying them out.
        RateLimiter::for('invite-lookup', fn (Request $request) => Limit::perMinute(30)->by('invite|'.$request->ip()));

        RateLimiter::for('invites', fn (Request $request) => [
            Limit::perMinute(5)->by('invites|'.$request->user()?->getAuthIdentifier()),
            Limit::perDay(50)->by('invites|'.$request->user()?->getAuthIdentifier()),
        ]);

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
