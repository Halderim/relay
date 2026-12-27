<?php

namespace App\Settings;

use App\Joining\JoinPolicy;
use Illuminate\Contracts\Cache\Repository as Cache;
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

        return array_key_exists($setting->value, $stored)
            ? $stored[$setting->value]
            : $setting->default();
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
            collect($settings)->mapWithKeys(fn (Setting $setting) => [$setting->value => $setting->rules()])->all(),
            attributes: collect($settings)->mapWithKeys(fn (Setting $setting) => [$setting->value => __($setting->label())])->all(),
        )->validate();

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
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
