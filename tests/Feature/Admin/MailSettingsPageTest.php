<?php

use App\Filament\Pages\Settings as SettingsPage;
use App\Joining\JoinPolicy;
use App\Mail\MailSettings;
use App\Mail\SmtpTester;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Replace the network with a tester that records what it was asked to send.
 */
function fakeSmtpTester(?Throwable $failure = null): object
{
    $tester = new class($failure) extends SmtpTester
    {
        /** @var list<array{smtp: array<string, mixed>, from: array<string, string>, to: string}> */
        public array $sent = [];

        public function __construct(private ?Throwable $failure) {}

        public function send(array $smtp, array $from, string $to): void
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }

            $this->sent[] = compact('smtp', 'from', 'to');
        }
    };

    app()->instance(SmtpTester::class, $tester);

    return $tester;
}

$smtpForm = [
    'smtp_host' => 'smtp.example.com',
    'smtp_port' => 587,
    'smtp_scheme' => 'smtp',
    'smtp_username' => 'chat',
    'smtp_password' => 'secret',
    'mail_from_address' => 'chat@example.com',
];

beforeEach(function () {
    $this->actingAs(owner());
});

test('the SMTP settings are saved, the password encrypted and kept when left empty', function () use ($smtpForm) {
    Livewire::test(SettingsPage::class)
        ->fillForm($smtpForm)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(MailSettings::class)->smtp())->toBe([
        'host' => 'smtp.example.com', 'port' => 587, 'scheme' => 'smtp', 'username' => 'chat', 'password' => 'secret',
    ]);

    Livewire::test(SettingsPage::class)
        ->assertFormSet(['smtp_host' => 'smtp.example.com', 'smtp_password' => null])
        ->fillForm(['smtp_port' => 2525])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get(Setting::SmtpPassword))->toBe('secret')
        ->and(app(Settings::class)->int(Setting::SmtpPort))->toBe(2525);
});

test('a sender address is needed with an SMTP host', function () use ($smtpForm) {
    Livewire::test(SettingsPage::class)
        ->fillForm([...$smtpForm, 'mail_from_address' => null])
        ->call('save')
        ->assertHasFormErrors(['mail_from_address']);
});

test('the test button sends to the Administrator with the typed settings and records the success', function () use ($smtpForm) {
    $tester = fakeSmtpTester();

    Livewire::test(SettingsPage::class)
        ->fillForm($smtpForm)
        ->call('sendTestMail', app(SmtpTester::class), app(MailSettings::class))
        ->assertNotified(__('admin.settings.test_sent', ['email' => owner()->email]));

    expect($tester->sent)->toHaveCount(1)
        ->and($tester->sent[0]['to'])->toBe(owner()->email)
        ->and($tester->sent[0]['smtp']['host'])->toBe('smtp.example.com')
        ->and($tester->sent[0]['from']['address'])->toBe('chat@example.com')
        ->and(app(MailSettings::class)->lastTestedAt())->not->toBeNull();
});

test('a failed test send is reported and not recorded', function () use ($smtpForm) {
    fakeSmtpTester(new RuntimeException('Connection could not be established with host "smtp.example.com:587"'));

    Livewire::test(SettingsPage::class)
        ->fillForm($smtpForm)
        ->call('sendTestMail', app(SmtpTester::class), app(MailSettings::class))
        ->assertNotified(__('admin.settings.test_failed'));

    expect(app(MailSettings::class)->lastTestedAt())->toBeNull();
});

describe('Open is locked until SMTP is tested', function () use ($smtpForm) {
    test('without a test send, Open is refused', function () use ($smtpForm) {
        Livewire::test(SettingsPage::class)
            ->fillForm([...$smtpForm, 'join_policy' => 'open'])
            ->call('save')
            ->assertHasFormErrors(['join_policy']);

        expect(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::InviteOnly);
    });

    test('after a successful test send of the same settings, Open can be chosen', function () use ($smtpForm) {
        fakeSmtpTester();

        Livewire::test(SettingsPage::class)
            ->fillForm($smtpForm)
            ->call('sendTestMail', app(SmtpTester::class), app(MailSettings::class))
            ->fillForm(['join_policy' => 'open'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(app(Settings::class)->joinPolicy())->toBe(JoinPolicy::Open);
    });

    test('changing the SMTP settings after the test locks Open again', function () use ($smtpForm) {
        fakeSmtpTester();

        Livewire::test(SettingsPage::class)
            ->fillForm($smtpForm)
            ->call('sendTestMail', app(SmtpTester::class), app(MailSettings::class))
            ->fillForm(['smtp_host' => 'other.example.com', 'join_policy' => 'open'])
            ->call('save')
            ->assertHasFormErrors(['join_policy']);
    });

    test('under Open, SMTP changes that were not tested are refused', function () {
        configureMail();
        app(Settings::class)->set(Setting::JoinPolicy, 'open');

        Livewire::test(SettingsPage::class)
            ->fillForm(['smtp_host' => 'other.example.com'])
            ->call('save')
            ->assertHasFormErrors(['join_policy']);

        expect(app(Settings::class)->nullableString(Setting::SmtpHost))->toBe('smtp.example.com');
    });

    test('the Settings module enforces it too', function () {
        configureMail(tested: false);

        expect(fn () => app(Settings::class)->set(Setting::JoinPolicy, 'open'))
            ->toThrow(ValidationException::class);
    });
});
