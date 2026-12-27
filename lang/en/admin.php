<?php

// Strings of the Filament Admin Panel.
return [
    'settings' => [
        'title' => 'Settings',
        'save' => 'Save',
        'saved' => 'Settings saved',
        'general' => 'General',
        'joining' => 'Joining',
        'mail' => 'Mail',
        'mail_off' => 'Mail is off: without an SMTP host, password reset by email and the Open Join Policy aren\'t available.',
        'mail_untested' => 'The saved SMTP settings haven\'t passed a test email yet.',
        'mail_tested' => 'The saved SMTP settings passed a test email :time.',
        'smtp_host_help' => 'Leave empty to turn mail off.',
        'scheme_smtp' => 'STARTTLS when offered (usually port 587)',
        'scheme_smtps' => 'TLS (usually port 465)',
        'password_kept' => 'Saved. Leave empty to keep it.',
        'send_test_mail' => 'Send test email',
        'test_needs_host' => 'Enter an SMTP host first.',
        'test_failed' => 'The test email couldn\'t be sent',
        'test_sent' => 'Test email sent to :email',
    ],
    'members' => [
        'reset_password' => 'Reset password',
        'reset_password_description' => 'Sets a new password and signs the Member out of devices they asked to be remembered on. Give the new password to them in person or through another channel.',
        'new_password' => 'New password',
        'password_reset' => 'Password of :member reset',
    ],
];
