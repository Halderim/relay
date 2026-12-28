<?php

namespace App\Providers;

use App\Attachments\AttachmentStorage;
use App\Mail\MailSettings;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Search\MessageSearchEngine;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Scout\EngineManager;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per process: it remembers which mail configuration it last applied.
        $this->app->singleton(MailSettings::class);
        $this->app->singleton(AttachmentStorage::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimits();
        $this->configureMail();
        $this->configureRouteBindings();
        // Scout's database driver, tuned for MariaDB FULLTEXT (see MessageSearchEngine).
        resolve(EngineManager::class)->extend('database', fn (): MessageSearchEngine => new MessageSearchEngine);
        $this->configureAttachmentStorage();
    }

    /**
     * Message routes take a Conversation, which a route names as {channel} or
     * {conversation}; bound explicitly, since the controllers type the interface.
     */
    protected function configureRouteBindings(): void
    {
        Route::model('channel', Channel::class);
        Route::model('conversation', DirectConversation::class);
    }

    /**
     * Attachment storage comes from the Settings (ADR 0003), applied the same way as mail.
     */
    protected function configureAttachmentStorage(): void
    {
        $this->app->afterResolving('filesystem', function (FilesystemManager $manager): void {
            $this->app->make(AttachmentStorage::class)->apply($manager);
        });

        Queue::before(function (): void {
            $this->app->make(AttachmentStorage::class)->apply($this->app->make('filesystem'));
        });
    }

    /**
     * Mail comes from the Settings (ADR 0003): applied when the mail manager is
     * first built, and again before every queued job, so long-running workers pick
     * up changed Settings without a restart.
     */
    protected function configureMail(): void
    {
        $this->app->afterResolving('mail.manager', function (MailManager $manager): void {
            $this->app->make(MailSettings::class)->apply($manager);
        });

        Queue::before(function (): void {
            $this->app->make(MailSettings::class)->apply($this->app->make('mail.manager'));
        });
    }

    /**
     * Fixed limits; the spec keeps them out of the Settings in v1.
     */
    protected function configureRateLimits(): void
    {
        // Five Messages in five seconds still allows a quick back-and-forth; the
        // per-minute cap stops a sustained flood that stays under the burst limit.
        RateLimiter::for('messages', function (Request $request): array {
            /** @var Member $member */
            $member = $request->user();

            $tooFast = function (Request $request, array $headers): never {
                throw ValidationException::withMessages([
                    'body' => __('chat.rate_limited', ['seconds' => $headers['Retry-After'] ?? 1]),
                ]);
            };

            return [
                Limit::perSecond(5, 5)->by('burst:'.$member->id)->response($tooFast),
                Limit::perMinute(30)->by('minute:'.$member->id)->response($tooFast),
            ];
        });

        // Reacting is a click, so allow more than posting, but not a script toggling emoji.
        // Clients send at most one typing event every three seconds; this leaves room for two tabs.
        RateLimiter::for('typing', fn (Request $request): Limit => Limit::perMinute(40)->by('typing:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('moderation', fn (Request $request): Limit => Limit::perMinute(30)->by('moderation:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('reactions', fn (Request $request): Limit => Limit::perMinute(60)->by('reactions:'.$request->user()?->getAuthIdentifier()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
