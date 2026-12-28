<?php

namespace App\Settings;

use App\Joining\JoinPolicy;
use App\Mail\MailSettings;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/**
 * Reads and writes Settings (ADR 0003). Values live in the `settings` table and
 * are cached as one entry; every write clears that entry, so the next request
 * sees the change without a restart.
 */
class Settings
{
    private const CACHE_KEY = 'settings';

    public function __construct(private Cache $cache) {}

    public function get(Setting $setting): mixed
    {
        $stored = $this->stored();

        if (! array_key_exists($setting->value, $stored) || $stored[$setting->value] === null) {
            return $setting->default();
        }

        $value = $stored[$setting->value];

        return $setting->isSecret() && is_string($value) ? Crypt::decryptString($value) : $value;
    }

    public function nullableString(Setting $setting): ?string
    {
        $value = $this->get($setting);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function string(Setting $setting): string
    {
        $value = $this->get($setting);

        if (! is_string($value)) {
            throw new UnexpectedValueException("Setting [{$setting->value}] is not a string.");
        }

        return $value;
    }

    public function int(Setting $setting): int
    {
        $value = $this->get($setting);

        if (! is_int($value)) {
            throw new UnexpectedValueException("Setting [{$setting->value}] is not an integer.");
        }

        return $value;
    }

    public function bool(Setting $setting): bool
    {
        $value = $this->get($setting);

        if (! is_bool($value)) {
            throw new UnexpectedValueException("Setting [{$setting->value}] is not a boolean.");
        }

        return $value;
    }

    public function joinPolicy(): JoinPolicy
    {
        return JoinPolicy::tryFrom($this->string(Setting::JoinPolicy)) ?? JoinPolicy::InviteOnly;
    }

    /**
     * Validate and store one Setting.
     *
     * @throws ValidationException keyed by the Setting's key
     */
    public function set(Setting $setting, mixed $value): void
    {
        $this->setMany([$setting->value => $value]);
    }

    /**
     * Validate all values first, then store them together.
     *
     * @param  array<string, mixed>  $values  keyed by Setting key (the enum value)
     *
     * @throws ValidationException keyed by the Setting keys
     */
    public function setMany(array $values): void
    {
        $settings = array_map(Setting::from(...), array_keys($values));

        Validator::make(
            $values,
            collect($settings)
                ->flatMap(fn (Setting $setting): array => array_filter([
                    $setting->value => $setting->rules(),
                    $setting->value.'.*' => $setting->itemRules(),
                ]))
                ->all(),
            attributes: collect($settings)->mapWithKeys(fn (Setting $setting) => [$setting->value => __($setting->label())])->all(),
        )->validate();

        $this->ensureOpenHasTestedMail($values);
        $this->ensureS3IsComplete($values);

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if (Setting::from($key)->isSecret() && is_string($value)) {
                    $value = Crypt::encryptString($value);
                }

                DB::table('settings')->upsert(
                    ['key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now()],
                    ['key'],
                    ['value', 'updated_at'],
                );
            }
        });

        // Clear now, and again once the surrounding transaction (if any) has committed,
        // so no request can cache the old values in between.
        $this->cache->forget(self::CACHE_KEY);
        DB::afterCommit(fn () => $this->cache->forget(self::CACHE_KEY));
    }

    /**
     * The allowed Attachment file extensions, lowercase.
     *
     * @return list<string>
     */
    public function attachmentTypes(): array
    {
        $types = $this->get(Setting::AttachmentTypes);

        return is_array($types) ? array_values(array_filter($types, 'is_string')) : [];
    }

    /**
     * S3 storage can't work without a bucket and credentials, judged on the
     * values as they will be stored.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function ensureS3IsComplete(array $values): void
    {
        $value = fn (Setting $setting): mixed => array_key_exists($setting->value, $values) ? $values[$setting->value] : $this->get($setting);

        if ($value(Setting::AttachmentStorage) !== 's3') {
            return;
        }

        $missing = collect([Setting::S3Bucket, Setting::S3Key, Setting::S3Secret])
            ->filter(fn (Setting $setting): bool => blank($value($setting)))
            ->mapWithKeys(fn (Setting $setting): array => [
                $setting->value => __('validation.required', ['attribute' => __($setting->label())]),
            ]);

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages($missing->all());
        }
    }

    /**
     * Open always sends verification emails, so it needs an SMTP configuration
     * that a test send has proven, judged on the values as they will be stored.
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function ensureOpenHasTestedMail(array $values): void
    {
        $value = fn (Setting $setting): mixed => array_key_exists($setting->value, $values) ? $values[$setting->value] : $this->get($setting);

        if ($value(Setting::JoinPolicy) !== JoinPolicy::Open->value) {
            return;
        }

        $tested = $value(Setting::SmtpTested);
        $signature = MailSettings::signature([
            'host' => $value(Setting::SmtpHost),
            'port' => $value(Setting::SmtpPort),
            'scheme' => $value(Setting::SmtpScheme),
            'username' => $value(Setting::SmtpUsername),
            'password' => $value(Setting::SmtpPassword),
        ]);

        if (! is_array($tested) || ! is_string($value(Setting::SmtpHost)) || ($tested['signature'] ?? null) !== $signature) {
            throw ValidationException::withMessages([Setting::JoinPolicy->value => __('joining.open_needs_tested_mail')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        /** @var array<string, mixed> */
        return $this->cache->rememberForever(self::CACHE_KEY, fn () => DB::table('settings')
            ->pluck('value', 'key')
            ->map(fn (string $value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR))
            ->all());
    }
}
