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
    case AttachmentStorage = 'attachment_storage';
    case S3Bucket = 's3_bucket';
    case S3Region = 's3_region';
    case S3Endpoint = 's3_endpoint';
    case S3PathStyle = 's3_path_style';
    case S3Key = 's3_key';
    case S3Secret = 's3_secret';
    case AttachmentMaxSize = 'attachment_max_size';
    case AttachmentMaxFiles = 'attachment_max_files';
    case AttachmentTypes = 'attachment_types';
    case IdleAfterMinutes = 'idle_after_minutes';
    case RequireAdminTwoFactor = 'require_admin_two_factor';
    case Logo = 'logo';
    case AccentColor = 'accent_color';
    case DefaultLanguage = 'default_language';
    case JoinRequestRetentionDays = 'join_request_retention_days';
    case AvatarMaxSize = 'avatar_max_size';
    case ReactionMaxEmoji = 'reaction_max_emoji';
    case DataExportRetentionDays = 'data_export_retention_days';
    case CustomEmojiMaxSize = 'custom_emoji_max_size';
    case CustomEmojiMaxCount = 'custom_emoji_max_count';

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
            // The `storage` volume, which the backup service archives.
            self::AttachmentStorage => 'local',
            self::S3Region => 'us-east-1',
            self::S3PathStyle => false,
            self::S3Bucket, self::S3Endpoint, self::S3Key, self::S3Secret => null,
            // Megabytes per file.
            self::AttachmentMaxSize => 10,
            // Files per Message.
            self::AttachmentMaxFiles => 10,
            // Without input for this long, a Member shows as idle.
            self::IdleAfterMinutes => 5,
            // Admin Panel accounts can change everything, so they get the extra lock unless switched off.
            self::RequireAdminTwoFactor => true,
            // No logo or accent colour: the built-in mark and theme.
            self::Logo, self::AccentColor => null,
            self::DefaultLanguage => 'en',
            // Rejected Join Requests stay visible to Administrators this long, then are erased.
            self::JoinRequestRetentionDays => 30,
            // Megabytes per upload; the stored avatar is far smaller.
            self::AvatarMaxSize => 5,
            // Different emoji on one Message, so it doesn't turn into a wall of them.
            self::ReactionMaxEmoji => 20,
            // A finished data export is offered this long, then erased (ADR 0004).
            self::DataExportRetentionDays => 7,
            // Kilobytes per file: opening the picker loads them all.
            self::CustomEmojiMaxSize => 512,
            // Custom Emojis on the Instance.
            self::CustomEmojiMaxCount => 200,
            // File extensions, lowercase.
            self::AttachmentTypes => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'md', 'csv', 'zip', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'mp3', 'mp4', 'webm'],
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
            self::AttachmentStorage => ['required', 'string', Rule::in(['local', 's3'])],
            self::S3Bucket, self::S3Key, self::S3Secret => ['nullable', 'string', 'max:255'],
            self::S3Region => ['required', 'string', 'max:64'],
            // For S3-compatible services such as MinIO or Cloudflare R2; empty means Amazon S3.
            self::S3Endpoint => ['nullable', 'url:http,https', 'max:255'],
            self::S3PathStyle => ['required', 'boolean'],
            // docker/php.ini and nginx allow 100 MB per file.
            self::AttachmentMaxSize => ['required', 'integer', 'between:1,100'],
            // PHP's max_file_uploads (docker/php.ini) accepts 20 files per request.
            self::AttachmentMaxFiles => ['required', 'integer', 'between:1,20'],
            self::AttachmentTypes => ['required', 'array', 'min:1', 'max:100'],
            self::IdleAfterMinutes => ['required', 'integer', 'between:1,120'],
            self::RequireAdminTwoFactor => ['required', 'boolean'],
            // A path on the private local disk (see Branding), never a URL.
            self::Logo => ['nullable', 'string', 'max:255', 'regex:/^branding\/[^\/]+$/'],
            self::AccentColor => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            self::DefaultLanguage => ['required', 'string', Rule::in(Branding::LOCALES)],
            self::JoinRequestRetentionDays => ['required', 'integer', 'between:1,365'],
            // docker/php.ini allows 100 MB per file; Avatars::MAX_PIXELS bounds the memory for decoding.
            self::AvatarMaxSize => ['required', 'integer', 'between:1,100'],
            self::ReactionMaxEmoji => ['required', 'integer', 'between:1,100'],
            // An export holds personal data, so it isn't kept for long.
            self::DataExportRetentionDays => ['required', 'integer', 'between:1,30'],
            self::CustomEmojiMaxSize => ['required', 'integer', 'between:16,5120'],
            self::CustomEmojiMaxCount => ['required', 'integer', 'between:1,1000'],
        };
    }

    /**
     * Rules for each item of a list Setting, applied as `key.*`.
     *
     * @return array<int, mixed>
     */
    public function itemRules(): array
    {
        return match ($this) {
            // An extension without the dot, such as pdf.
            self::AttachmentTypes => ['required', 'string', 'regex:/^[a-z0-9]{1,10}$/', 'distinct'],
            default => [],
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
        return $this === self::SmtpPassword || $this === self::S3Secret;
    }
}
