<?php

namespace App\Filament\Pages;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Joining\JoinPolicy;
use App\Mail\MailSettings;
use App\Mail\SmtpTester;
use App\Models\Member;
use App\Settings\Setting;
use App\Settings\Settings as InstanceSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
            Setting::SmtpHost->value => $settings->nullableString(Setting::SmtpHost),
            Setting::SmtpPort->value => $settings->int(Setting::SmtpPort),
            Setting::SmtpScheme->value => $settings->string(Setting::SmtpScheme),
            Setting::SmtpUsername->value => $settings->nullableString(Setting::SmtpUsername),
            // The stored password is never sent to the browser; empty keeps it.
            Setting::SmtpPassword->value => null,
            Setting::MailFromAddress->value => $settings->nullableString(Setting::MailFromAddress),
            Setting::MailFromName->value => $settings->nullableString(Setting::MailFromName),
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

    public function save(InstanceSettings $settings, MailSettings $mail): void
    {
        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        // An empty password field keeps the stored password.
        if (blank($state[Setting::SmtpPassword->value] ?? null)) {
            unset($state[Setting::SmtpPassword->value]);
        }

        try {
            $settings->setMany($state);
        } catch (ValidationException $exception) {
            // The Settings module keys errors by Setting; the form's fields live under data.
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => ['data.'.$key => $messages])->all(),
            );
        }

        $mail->apply(app('mail.manager'));

        $this->data[Setting::SmtpPassword->value] = null;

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
