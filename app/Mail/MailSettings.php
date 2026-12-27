<?php

namespace App\Mail;

use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\QueryException;
use Illuminate\Mail\MailManager;

/**
 * Mail as the Settings describe it (ADR 0003): the SMTP Settings become the
 * default mailer at runtime, never `.env`. Without an SMTP host, mail goes to
 * the log and nothing that depends on mail (password reset, Open) is offered.
 */
class MailSettings
{
    /** The configuration last applied in this process, to rebuild mailers only on a change. */
    private ?string $applied = null;

    public function __construct(
        private readonly Settings $settings,
        private readonly Config $config,
    ) {}

    public function isConfigured(): bool
    {
        return $this->settings->nullableString(Setting::SmtpHost) !== null;
    }

    /**
     * Whether a test send succeeded with exactly the stored SMTP configuration.
     */
    public function isTested(): bool
    {
        return $this->isConfigured() && $this->testedSignatureMatches(self::signature($this->smtp()));
    }

    /**
     * Whether a test send succeeded with this SMTP configuration, as typed into a form.
     *
     * @param  array{host: mixed, port: mixed, scheme: mixed, username: mixed, password: mixed}  $smtp
     */
    public function isTestedWith(array $smtp): bool
    {
        return $this->testedSignatureMatches(self::signature($smtp));
    }

    public function lastTestedAt(): ?string
    {
        $tested = $this->settings->get(Setting::SmtpTested);

        return is_array($tested) && is_string($tested['at'] ?? null) ? $tested['at'] : null;
    }

    /**
     * Remember a successful test send of this SMTP configuration.
     *
     * @param  array{host: mixed, port: mixed, scheme: mixed, username: mixed, password: mixed}  $smtp
     */
    public function recordSuccessfulTest(array $smtp): void
    {
        $this->settings->set(Setting::SmtpTested, [
            'at' => now()->toIso8601String(),
            'signature' => self::signature($smtp),
        ]);
    }

    /**
     * The stored SMTP configuration.
     *
     * @return array{host: string|null, port: int, scheme: string, username: string|null, password: string|null}
     */
    public function smtp(): array
    {
        return [
            'host' => $this->settings->nullableString(Setting::SmtpHost),
            'port' => $this->settings->int(Setting::SmtpPort),
            'scheme' => $this->settings->string(Setting::SmtpScheme),
            'username' => $this->settings->nullableString(Setting::SmtpUsername),
            'password' => $this->settings->nullableString(Setting::SmtpPassword),
        ];
    }

    /**
     * @return array{address: string, name: string}
     */
    public function from(): array
    {
        $instanceName = $this->settings->string(Setting::InstanceName);
        $host = parse_url((string) $this->config->get('app.url'), PHP_URL_HOST) ?: 'localhost';

        return [
            'address' => $this->settings->nullableString(Setting::MailFromAddress) ?? 'no-reply@'.$host,
            'name' => $this->settings->nullableString(Setting::MailFromName) ?? $instanceName,
        ];
    }

    /**
     * Identifies an SMTP configuration, password included, without storing the
     * password in the clear: an HMAC with the APP_KEY.
     *
     * @param  array{host: mixed, port: mixed, scheme: mixed, username: mixed, password: mixed}  $smtp
     */
    public static function signature(array $smtp): string
    {
        $normalised = [
            'host' => is_string($smtp['host']) ? trim($smtp['host']) : '',
            'port' => (int) $smtp['port'],
            'scheme' => (string) $smtp['scheme'],
            'username' => is_string($smtp['username']) ? $smtp['username'] : '',
            'password' => is_string($smtp['password']) ? $smtp['password'] : '',
        ];

        return hash_hmac('sha256', json_encode($normalised, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /**
     * The mailer config for an SMTP configuration, stored or typed into a form.
     *
     * @param  array{host: mixed, port: mixed, scheme: mixed, username: mixed, password: mixed}  $smtp
     * @return array<string, mixed>
     */
    public function mailerConfig(array $smtp): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $smtp['scheme'],
            'host' => $smtp['host'],
            'port' => (int) $smtp['port'],
            'username' => $smtp['username'],
            'password' => $smtp['password'],
            // Fail a dead server in seconds, not minutes, during a request.
            'timeout' => 10,
            'local_domain' => $this->config->get('mail.mailers.smtp.local_domain'),
        ];
    }

    /**
     * Point Laravel's mail config at the Settings, and drop mailers built from an
     * older configuration. Safe to call often: it only rebuilds on a change.
     */
    public function apply(MailManager $manager): void
    {
        try {
            $smtp = $this->smtp();
            $from = $this->from();
        } catch (QueryException) {
            // No database yet (e.g. before migrations): leave mail as it is.
            return;
        }

        $signature = self::signature($smtp).'|'.$from['address'].'|'.$from['name'];

        if ($signature === $this->applied) {
            return;
        }

        $this->config->set('mail.default', $smtp['host'] === null ? 'log' : 'smtp');
        $this->config->set('mail.mailers.smtp', $this->mailerConfig($smtp));
        $this->config->set('mail.from', $from);

        $manager->forgetMailers();
        $this->applied = $signature;
    }

    private function testedSignatureMatches(string $signature): bool
    {
        $tested = $this->settings->get(Setting::SmtpTested);

        return is_array($tested) && ($tested['signature'] ?? null) === $signature;
    }
}
