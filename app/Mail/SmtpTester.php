<?php

namespace App\Mail;

use Illuminate\Mail\MailManager;
use Illuminate\Mail\Message;

/**
 * Sends the test email of the Settings page through an SMTP configuration that
 * hasn't been saved yet. A separate class so tests can replace the network.
 */
class SmtpTester
{
    public function __construct(
        private readonly MailManager $mail,
        private readonly MailSettings $settings,
    ) {}

    /**
     * @param  array{host: mixed, port: mixed, scheme: mixed, username: mixed, password: mixed}  $smtp
     * @param  array{address: string, name: string}  $from
     *
     * @throws \Throwable when the server refuses or can't be reached
     */
    public function send(array $smtp, array $from, string $to): void
    {
        $this->mail->build($this->settings->mailerConfig($smtp))
            ->raw(__('settings.test_mail_body'), function (Message $message) use ($from, $to): void {
                $message->from($from['address'], $from['name'])
                    ->to($to)
                    ->subject(__('settings.test_mail_subject'));
            });
    }
}
