<?php

namespace App\Settings;

/**
 * Every behavioural option of the Instance (ADR 0003). A case declares its
 * stored key (the enum value), its default and its validation rules.
 *
 * To add a Setting, add a case and extend the three match expressions.
 */
enum Setting: string
{
    case InstanceName = 'instance_name';

    /**
     * The value returned while the Setting has never been written.
     */
    public function default(): mixed
    {
        return match ($this) {
            self::InstanceName => 'Chat',
        };
    }

    /**
     * Laravel validation rules applied to every write.
     *
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return match ($this) {
            self::InstanceName => ['required', 'string', 'max:100'],
        };
    }

    /**
     * The translation key of the Setting's label, for forms and validation messages.
     */
    public function label(): string
    {
        return match ($this) {
            self::InstanceName => 'settings.instance_name',
        };
    }
}
