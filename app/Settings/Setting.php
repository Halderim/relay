<?php

namespace App\Settings;

use App\Joining\JoinPolicy;
use Illuminate\Validation\Rule;

/**
 * Every behavioural option of the Instance (ADR 0003). A case declares its
 * stored key (the enum value), its default and its validation rules.
 *
 * To add a Setting, add a case and extend the three match expressions.
 */
enum Setting: string
{
    case InstanceName = 'instance_name';
    case JoinPolicy = 'join_policy';

    /**
     * The value returned while the Setting has never been written.
     */
    public function default(): mixed
    {
        return match ($this) {
            self::InstanceName => 'Chat',
            // Invite-only, so a fresh Instance isn't open to spam.
            self::JoinPolicy => JoinPolicy::InviteOnly->value,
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
            self::JoinPolicy => ['required', 'string', Rule::in(JoinPolicy::availableValues())],
        };
    }

    /**
     * The translation key of the Setting's label, for forms and validation messages.
     */
    public function label(): string
    {
        return match ($this) {
            self::InstanceName => 'settings.instance_name',
            self::JoinPolicy => 'settings.join_policy',
        };
    }
}
