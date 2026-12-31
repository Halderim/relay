<?php

namespace App\Filament\Pages;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Attachments\AttachmentStorage;
use App\Attachments\UploadLimits;
use App\Joining\JoinPolicy;
use App\Mail\MailSettings;
use App\Mail\SmtpTester;
use App\Models\Member;
use App\Settings\AppIcons;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings as InstanceSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Edits the Instance's Settings through the Settings module (ADR 0003).
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $slug = 'settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $member = Auth::user();

        return $member instanceof Member && app(Authorisation::class)->can($member, Permission::AccessAdminPanel);
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.settings.title');
    }

    public function mount(InstanceSettings $settings): void
    {
        $this->form->fill([
            Setting::InstanceName->value => $settings->string(Setting::InstanceName),
            Setting::JoinPolicy->value => $settings->joinPolicy()->value,
            Setting::JoinRequestRetentionDays->value => $settings->int(Setting::JoinRequestRetentionDays),
            Setting::DataExportRetentionDays->value => $settings->int(Setting::DataExportRetentionDays),
            Setting::AvatarMaxSize->value => $settings->int(Setting::AvatarMaxSize),
            Setting::ReactionMaxEmoji->value => $settings->int(Setting::ReactionMaxEmoji),
            Setting::CustomEmojiMaxSize->value => $settings->int(Setting::CustomEmojiMaxSize),
            Setting::CustomEmojiMaxCount->value => $settings->int(Setting::CustomEmojiMaxCount),
            Setting::IdleAfterMinutes->value => $settings->int(Setting::IdleAfterMinutes),
            Setting::RequireAdminTwoFactor->value => $settings->bool(Setting::RequireAdminTwoFactor),
            Setting::SmtpHost->value => $settings->nullableString(Setting::SmtpHost),
            Setting::SmtpPort->value => $settings->int(Setting::SmtpPort),
            Setting::SmtpScheme->value => $settings->string(Setting::SmtpScheme),
            Setting::SmtpUsername->value => $settings->nullableString(Setting::SmtpUsername),
            // The stored password is never sent to the browser; empty keeps it.
            Setting::SmtpPassword->value => null,
            Setting::MailFromAddress->value => $settings->nullableString(Setting::MailFromAddress),
            Setting::MailFromName->value => $settings->nullableString(Setting::MailFromName),
            Setting::AttachmentStorage->value => $settings->string(Setting::AttachmentStorage),
            Setting::S3Bucket->value => $settings->nullableString(Setting::S3Bucket),
            Setting::S3Region->value => $settings->string(Setting::S3Region),
            Setting::S3Endpoint->value => $settings->nullableString(Setting::S3Endpoint),
            Setting::S3PathStyle->value => $settings->bool(Setting::S3PathStyle),
            Setting::S3Key->value => $settings->nullableString(Setting::S3Key),
            // Like the SMTP password, never sent to the browser; empty keeps it.
            Setting::S3Secret->value => null,
            Setting::AttachmentMaxSize->value => $settings->int(Setting::AttachmentMaxSize),
            Setting::AttachmentMaxFiles->value => $settings->int(Setting::AttachmentMaxFiles),
            Setting::AttachmentTypes->value => $settings->attachmentTypes(),
            Setting::Logo->value => $settings->nullableString(Setting::Logo),
            Setting::AccentColor->value => $settings->nullableString(Setting::AccentColor),
            Setting::DefaultLanguage->value => $settings->string(Setting::DefaultLanguage),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('admin.settings.general'))->schema([
                    TextInput::make(Setting::InstanceName->value)
                        ->label(__(Setting::InstanceName->label()))
                        ->rules(Setting::InstanceName->rules())
                        ->required(),
                    TextInput::make(Setting::IdleAfterMinutes->value)
                        ->label(__(Setting::IdleAfterMinutes->label()))
                        ->helperText(__('admin.settings.idle_after_minutes_help'))
                        ->integer()
                        ->suffix(__('admin.settings.minutes'))
                        ->rules(Setting::IdleAfterMinutes->rules())
                        ->required(),
                ]),
                Section::make(__('admin.settings.branding'))
                    ->description(__('admin.settings.branding_help'))
                    ->columns(2)
                    ->schema([
                        FileUpload::make(Setting::Logo->value)
                            ->label(__(Setting::Logo->label()))
                            ->helperText(__('admin.settings.logo_help'))
                            ->disk(Branding::LOGO_DISK)
                            ->directory('branding')
                            ->visibility('private')
                            ->image()
                            // No SVG: it could carry scripts, and the logo is served from this site.
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/gif'])
                            ->maxSize(1024),
                        ColorPicker::make(Setting::AccentColor->value)
                            ->label(__(Setting::AccentColor->label()))
                            ->helperText(__('admin.settings.accent_color_help'))
                            ->hex()
                            ->rules(Setting::AccentColor->rules()),
                        Select::make(Setting::DefaultLanguage->value)
                            ->label(__(Setting::DefaultLanguage->label()))
                            ->helperText(__('admin.settings.default_language_help'))
                            ->options(Branding::languageNames())
                            ->rules(Setting::DefaultLanguage->rules())
                            ->selectablePlaceholder(false)
                            ->required(),
                    ]),
                Section::make(__('admin.settings.security'))->schema([
                    Toggle::make(Setting::RequireAdminTwoFactor->value)
                        ->label(__(Setting::RequireAdminTwoFactor->label()))
                        ->helperText(__('admin.settings.require_admin_two_factor_help')),
                ]),
                Section::make(__('admin.settings.mail'))
                    ->description(fn (): string => $this->mailStatus())
                    ->columns(2)
                    ->schema([
                        TextInput::make(Setting::SmtpHost->value)
                            ->label(__(Setting::SmtpHost->label()))
                            ->helperText(__('admin.settings.smtp_host_help'))
                            ->rules(Setting::SmtpHost->rules())
                            ->live(onBlur: true),
                        TextInput::make(Setting::SmtpPort->value)
                            ->label(__(Setting::SmtpPort->label()))
                            ->integer()
                            ->rules(Setting::SmtpPort->rules())
                            ->required()
                            ->live(onBlur: true),
                        Select::make(Setting::SmtpScheme->value)
                            ->label(__(Setting::SmtpScheme->label()))
                            ->options([
                                'smtp' => __('admin.settings.scheme_smtp'),
                                'smtps' => __('admin.settings.scheme_smtps'),
                            ])
                            ->rules(Setting::SmtpScheme->rules())
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live(),
                        TextInput::make(Setting::SmtpUsername->value)
                            ->label(__(Setting::SmtpUsername->label()))
                            ->rules(Setting::SmtpUsername->rules())
                            ->autocomplete('off')
                            ->live(onBlur: true),
                        TextInput::make(Setting::SmtpPassword->value)
                            ->label(__(Setting::SmtpPassword->label()))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->placeholder(fn (InstanceSettings $settings): ?string => $settings->nullableString(Setting::SmtpPassword) !== null ? (string) __('admin.settings.password_kept') : null)
                            ->rules(Setting::SmtpPassword->rules())
                            ->live(onBlur: true),
                        TextInput::make(Setting::MailFromAddress->value)
                            ->label(__(Setting::MailFromAddress->label()))
                            ->email()
                            ->requiredWith(Setting::SmtpHost->value)
                            ->rules(Setting::MailFromAddress->rules()),
                        TextInput::make(Setting::MailFromName->value)
                            ->label(__(Setting::MailFromName->label()))
                            ->placeholder(fn (InstanceSettings $settings): string => $settings->string(Setting::InstanceName))
                            ->rules(Setting::MailFromName->rules()),
                        Actions::make([
                            Action::make('sendTestMail')
                                ->label(__('admin.settings.send_test_mail'))
                                ->icon(Heroicon::OutlinedPaperAirplane)
                                ->color('gray')
                                ->action(fn (SmtpTester $tester, MailSettings $mail) => $this->sendTestMail($tester, $mail)),
                        ])->columnSpanFull(),
                    ]),
                Section::make(__('admin.settings.attachments'))
                    ->columns(2)
                    ->schema([
                        TextInput::make(Setting::AttachmentMaxSize->value)
                            ->label(__(Setting::AttachmentMaxSize->label()))
                            ->helperText(__('admin.settings.attachment_max_size_help', ['max' => UploadLimits::megabytes(app(UploadLimits::class)->fileBytes())]))
                            ->integer()
                            ->suffix('MB')
                            ->rules(Setting::AttachmentMaxSize->rules())
                            ->required(),
                        TextInput::make(Setting::AttachmentMaxFiles->value)
                            ->label(__(Setting::AttachmentMaxFiles->label()))
                            ->helperText(__('admin.settings.attachment_max_files_help', ['total' => UploadLimits::megabytes(app(UploadLimits::class)->filesBytes())]))
                            ->integer()
                            ->rules(Setting::AttachmentMaxFiles->rules())
                            ->required(),
                        TagsInput::make(Setting::AttachmentTypes->value)
                            ->label(__(Setting::AttachmentTypes->label()))
                            ->helperText(__('admin.settings.attachment_types_help'))
                            // Each type is checked by the Settings module once save() has normalised it.
                            ->rules(Setting::AttachmentTypes->rules())
                            ->required(),
                        Radio::make(Setting::AttachmentStorage->value)
                            ->label(__(Setting::AttachmentStorage->label()))
                            ->options([
                                'local' => __('admin.settings.storage_local'),
                                's3' => __('admin.settings.storage_s3'),
                            ])
                            ->descriptions([
                                'local' => __('admin.settings.storage_local_help'),
                                's3' => __('admin.settings.storage_s3_help'),
                            ])
                            ->rules(Setting::AttachmentStorage->rules())
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make(Setting::S3Bucket->value)
                            ->label(__(Setting::S3Bucket->label()))
                            ->rules(Setting::S3Bucket->rules())
                            ->requiredIf(Setting::AttachmentStorage->value, 's3')
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                        TextInput::make(Setting::S3Region->value)
                            ->label(__(Setting::S3Region->label()))
                            ->rules(Setting::S3Region->rules())
                            ->required()
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                        TextInput::make(Setting::S3Endpoint->value)
                            ->label(__(Setting::S3Endpoint->label()))
                            ->helperText(__('admin.settings.s3_endpoint_help'))
                            ->url()
                            ->rules(Setting::S3Endpoint->rules())
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                        Toggle::make(Setting::S3PathStyle->value)
                            ->label(__(Setting::S3PathStyle->label()))
                            ->helperText(__('admin.settings.s3_path_style_help'))
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                        TextInput::make(Setting::S3Key->value)
                            ->label(__(Setting::S3Key->label()))
                            ->rules(Setting::S3Key->rules())
                            ->autocomplete('off')
                            ->requiredIf(Setting::AttachmentStorage->value, 's3')
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                        TextInput::make(Setting::S3Secret->value)
                            ->label(__(Setting::S3Secret->label()))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->placeholder(fn (InstanceSettings $settings): ?string => $settings->nullableString(Setting::S3Secret) !== null ? (string) __('admin.settings.password_kept') : null)
                            ->rules(Setting::S3Secret->rules())
                            // Only needed when none is stored yet.
                            ->required(fn (Get $get, InstanceSettings $settings): bool => $get(Setting::AttachmentStorage->value) === 's3' && $settings->nullableString(Setting::S3Secret) === null)
                            ->visible(fn (Get $get): bool => $get(Setting::AttachmentStorage->value) === 's3'),
                    ]),
                Section::make(__('admin.settings.avatars_and_reactions'))
                    ->columns(2)
                    ->schema([
                        TextInput::make(Setting::AvatarMaxSize->value)
                            ->label(__(Setting::AvatarMaxSize->label()))
                            ->integer()
                            ->suffix('MB')
                            ->rules(Setting::AvatarMaxSize->rules())
                            ->required(),
                        TextInput::make(Setting::ReactionMaxEmoji->value)
                            ->label(__(Setting::ReactionMaxEmoji->label()))
                            ->helperText(__('admin.settings.reaction_max_emoji_help'))
                            ->integer()
                            ->rules(Setting::ReactionMaxEmoji->rules())
                            ->required(),
                    ]),
                Section::make(__('emojis.custom_emojis'))
                    ->columns(2)
                    ->schema([
                        TextInput::make(Setting::CustomEmojiMaxSize->value)
                            ->label(__(Setting::CustomEmojiMaxSize->label()))
                            ->integer()
                            ->suffix('KB')
                            ->rules(Setting::CustomEmojiMaxSize->rules())
                            ->required(),
                        TextInput::make(Setting::CustomEmojiMaxCount->value)
                            ->label(__(Setting::CustomEmojiMaxCount->label()))
                            ->helperText(__('admin.settings.custom_emoji_max_count_help'))
                            ->integer()
                            ->rules(Setting::CustomEmojiMaxCount->rules())
                            ->required(),
                    ]),
                Section::make(__('admin.settings.joining'))->schema([
                    Radio::make(Setting::JoinPolicy->value)
                        ->label(__(Setting::JoinPolicy->label()))
                        ->options(collect(JoinPolicy::cases())->mapWithKeys(fn (JoinPolicy $policy): array => [$policy->value => $policy->label()])->all())
                        ->descriptions(collect(JoinPolicy::cases())->mapWithKeys(fn (JoinPolicy $policy): array => [$policy->value => __('joining.policy_descriptions.'.$policy->value)])->all())
                        // Open is offered once the SMTP settings in the form have passed a test send.
                        ->disableOptionWhen(fn (string $value, Get $get, MailSettings $mail): bool => $value === JoinPolicy::Open->value
                            && $get('join_policy') !== JoinPolicy::Open->value
                            && ! ($this->smtpFromForm($get)['host'] !== null && $mail->isTestedWith($this->smtpFromForm($get))))
                        ->rules(Setting::JoinPolicy->rules())
                        ->required(),
                ]),
                Section::make(__('admin.settings.retention'))
                    ->description(__('admin.settings.retention_description'))
                    ->columns(2)
                    ->schema([
                        TextInput::make(Setting::JoinRequestRetentionDays->value)
                            ->label(__(Setting::JoinRequestRetentionDays->label()))
                            ->helperText(__('admin.settings.join_request_retention_days_help'))
                            ->integer()
                            ->suffix(__('admin.settings.days'))
                            ->rules(Setting::JoinRequestRetentionDays->rules())
                            ->required(),
                        TextInput::make(Setting::DataExportRetentionDays->value)
                            ->label(__(Setting::DataExportRetentionDays->label()))
                            ->helperText(__('admin.settings.data_export_retention_days_help'))
                            ->integer()
                            ->suffix(__('admin.settings.days'))
                            ->rules(Setting::DataExportRetentionDays->rules())
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label(__('admin.settings.save'))
                            ->submit('save'),
                    ]),
                ]),
        ]);
    }

    /**
     * The attachment Settings may only allow what the server accepts: beyond it a
     * Message's upload fails before validation could explain why (UploadLimits).
     *
     * @param  array<string, mixed>  $state
     */
    private function refuseOverServerLimits(array $state): void
    {
        $limits = app(UploadLimits::class);
        $size = (int) ($state[Setting::AttachmentMaxSize->value] ?? 0);
        $count = (int) ($state[Setting::AttachmentMaxFiles->value] ?? 0);
        $megabyte = 1024 * 1024;

        if ($size * $megabyte > $limits->fileBytes()) {
            throw ValidationException::withMessages([
                'data.'.Setting::AttachmentMaxSize->value => __('admin.settings.attachment_max_size_over_server', ['max' => UploadLimits::megabytes($limits->fileBytes())]),
            ]);
        }

        if ($size * $count * $megabyte > $limits->filesBytes()) {
            throw ValidationException::withMessages([
                'data.'.Setting::AttachmentMaxFiles->value => __('admin.settings.attachment_total_over_server', [
                    'count' => $count,
                    'size' => $size,
                    'total' => UploadLimits::megabytes($limits->filesBytes()),
                ]),
            ]);
        }
    }

    public function save(InstanceSettings $settings, MailSettings $mail, AttachmentStorage $storage): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        // An empty password field keeps the stored password; S3 fields hidden
        // while local storage is chosen keep their stored values.
        foreach ([Setting::SmtpPassword, Setting::S3Secret] as $secret) {
            if (blank($state[$secret->value] ?? null)) {
                unset($state[$secret->value]);
            }
        }

        // Typed as ".PDF" or "pdf", stored as "pdf".
        if (is_array($state[Setting::AttachmentTypes->value] ?? null)) {
            $state[Setting::AttachmentTypes->value] = collect($state[Setting::AttachmentTypes->value])
                ->map(fn (mixed $type): string => strtolower(ltrim(trim((string) $type), '.')))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $this->refuseOverServerLimits($state);

        $oldLogo = $settings->nullableString(Setting::Logo);

        try {
            $settings->setMany($state);
        } catch (ValidationException $exception) {
            // The Settings module keys errors by Setting; the form's fields live under data.
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => ['data.'.$key => $messages])->all(),
            );
        }

        // A replaced or removed logo's file goes (ADR 0004 keeps nothing unused).
        if ($oldLogo !== null && $oldLogo !== ($state[Setting::Logo->value] ?? null)) {
            app(Branding::class)->deleteLogoFile($oldLogo);
            app(AppIcons::class)->forget();
        }

        $mail->apply(app('mail.manager'));
        $storage->apply(app('filesystem'));

        $this->data[Setting::SmtpPassword->value] = null;
        $this->data[Setting::S3Secret->value] = null;

        Notification::make()
            ->success()
            ->title(__('admin.settings.saved'))
            ->send();
    }

    /**
     * Send a test email with the SMTP settings as typed (saved or not) to the
     * signed-in Administrator, and remember a success for exactly that configuration.
     */
    public function sendTestMail(SmtpTester $tester, MailSettings $mail): void
    {
        /** @var Member $member */
        $member = Auth::user();
        $smtp = $this->smtpFromForm(fn (string $key): mixed => $this->data[$key] ?? null);

        if ($smtp['host'] === null) {
            Notification::make()->danger()->title(__('admin.settings.test_needs_host'))->send();

            return;
        }

        $from = $mail->from();
        $fromAddress = $this->data[Setting::MailFromAddress->value] ?? null;
        $fromName = $this->data[Setting::MailFromName->value] ?? null;

        try {
            $tester->send($smtp, [
                'address' => is_string($fromAddress) && $fromAddress !== '' ? $fromAddress : $from['address'],
                'name' => is_string($fromName) && $fromName !== '' ? $fromName : $from['name'],
            ], $member->email);
        } catch (Throwable $exception) {
            Notification::make()
                ->danger()
                ->title(__('admin.settings.test_failed'))
                // The transport's message names the host and the SMTP reply, not the password.
                ->body($exception->getMessage())
                ->persistent()
                ->send();

            return;
        }

        $mail->recordSuccessfulTest($smtp);

        Notification::make()
            ->success()
            ->title(__('admin.settings.test_sent', ['email' => $member->email]))
            ->send();
    }

    /**
     * The SMTP configuration as typed into the form; an empty password means the stored one.
     *
     * @param  Get|callable(string): mixed  $get
     * @return array{host: string|null, port: int, scheme: string, username: string|null, password: string|null}
     */
    private function smtpFromForm(callable $get): array
    {
        $string = fn (string $key): ?string => is_string($get($key)) && trim($get($key)) !== '' ? trim($get($key)) : null;
        $password = $string(Setting::SmtpPassword->value) ?? app(InstanceSettings::class)->nullableString(Setting::SmtpPassword);

        return [
            'host' => $string(Setting::SmtpHost->value),
            'port' => (int) $get(Setting::SmtpPort->value),
            'scheme' => $string(Setting::SmtpScheme->value) ?? 'smtp',
            'username' => $string(Setting::SmtpUsername->value),
            'password' => $password,
        ];
    }

    private function mailStatus(): string
    {
        $mail = app(MailSettings::class);

        if (! $mail->isConfigured()) {
            return __('admin.settings.mail_off');
        }

        $at = $mail->lastTestedAt();

        return $mail->isTested() && $at !== null
            ? __('admin.settings.mail_tested', ['time' => Carbon::parse($at)->diffForHumans()])
            : __('admin.settings.mail_untested');
    }
}
