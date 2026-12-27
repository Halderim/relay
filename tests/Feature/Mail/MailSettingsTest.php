<?php

use App\Mail\MailSettings;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

test('without an SMTP host, mail goes to the log whatever the environment says', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'env-host.example.com']);
    app()->forgetInstance('mail.manager');

    Mail::mailer();

    expect(config('mail.default'))->toBe('log')
        ->and(app(MailSettings::class)->isConfigured())->toBeFalse();
});

test('the SMTP Settings become the mail transport at runtime', function () {
    configureMail();
    app(Settings::class)->setMany(['smtp_port' => 2525, 'mail_from_name' => 'Book Club Mail']);
    app()->forgetInstance('mail.manager');

    $transport = Mail::mailer()->getSymfonyTransport();

    expect(config('mail.default'))->toBe('smtp')
        ->and($transport)->toBeInstanceOf(EsmtpTransport::class)
        ->and($transport->getStream()->getHost())->toBe('smtp.example.com')
        ->and($transport->getStream()->getPort())->toBe(2525)
        ->and($transport->getUsername())->toBe('chat')
        ->and($transport->getPassword())->toBe('secret')
        ->and(config('mail.from'))->toBe(['address' => 'chat@example.com', 'name' => 'Book Club Mail']);
});

test('the sender name falls back to the Instance name', function () {
    configureMail();
    app(Settings::class)->set(Setting::InstanceName, 'Book Club');

    expect(app(MailSettings::class)->from())->toBe(['address' => 'chat@example.com', 'name' => 'Book Club']);
});

test('queue workers pick up changed SMTP Settings before the next job', function () {
    Mail::mailer();
    expect(config('mail.default'))->toBe('log');

    configureMail();
    // A queued job, run by the sync driver with the same worker events.
    dispatch(fn () => null);

    expect(config('mail.default'))->toBe('smtp')
        ->and(Mail::mailer()->getSymfonyTransport()->getStream()->getHost())->toBe('smtp.example.com');
});

test('the SMTP password is stored encrypted', function () {
    configureMail();

    $stored = DB::table('settings')->where('key', 'smtp_password')->value('value');

    expect($stored)->not->toContain('secret')
        ->and(app(Settings::class)->get(Setting::SmtpPassword))->toBe('secret');
});

test('a test send counts only for the exact SMTP configuration it used', function () {
    configureMail();
    expect(app(MailSettings::class)->isTested())->toBeTrue();

    app(Settings::class)->set(Setting::SmtpPassword, 'changed');

    expect(app(MailSettings::class)->isTested())->toBeFalse();
});
