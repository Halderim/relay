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
    case SmtpHost = 'smtp_host';
    case SmtpPort = 'smtp_port';
    case SmtpScheme = 'smtp_scheme';
    case SmtpUsername = 'smtp_username';
    case SmtpPassword = 'smtp_password';
    case MailFromAddress = 'mail_from_address';
    case MailFromName = 'mail_from_name';
    case SmtpTested = 'smtp_tested';

    /**
     * The value returned while the Setting has never been written.
     */
    public function default(): mixed
    {
        return match ($this) {
            self::InstanceName => 'Chat',
            // Invite-only, so a fresh Instance isn't open to spam.
            self::JoinPolicy => JoinPolicy::InviteOnly->value,
            self::SmtpPort => 587,
            self::SmtpScheme => 'smtp',
            self::SmtpHost, self::SmtpUsername, self::SmtpPassword, self::MailFromAddress, self::MailFromName, self::SmtpTested => null,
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
            self::JoinPolicy => ['required', 'string', Rule::enum(JoinPolicy::class)],
            self::SmtpHost => ['nullable', 'string', 'max:255'],
            self::SmtpPort => ['required', 'integer', 'between:1,65535'],
            // smtp: plain, upgraded with STARTTLS when offered (port 587/25); smtps: TLS from the start (port 465).
            self::SmtpScheme => ['required', 'string', Rule::in(['smtp', 'smtps'])],
            self::SmtpUsername, self::SmtpPassword => ['nullable', 'string', 'max:255'],
            self::MailFromAddress => ['nullable', 'email', 'max:255'],
            self::MailFromName => ['nullable', 'string', 'max:100'],
            // The last successful test send: when, and for which SMTP configuration (see MailSettings::signature()).
            self::SmtpTested => ['nullable', 'array:at,signature'],
        };
    }

    /**
     * The translation key of the Setting's label, for forms and validation messages.
     */
    public function label(): string
    {
        return 'settings.'.$this->value;
    }

    /**
     * Stored encrypted with the APP_KEY, so a database dump doesn't reveal it.
     */
    public function isSecret(): bool
    {
        return $this === self::SmtpPassword;
    }
}
