<?php

// Account screens: logging in, password reset, settings, two-factor
// authentication and passkeys.
return [
    'email' => 'Email',
    'email_address' => 'Email address',
    'email_placeholder' => 'email@example.com',
    'password' => 'Password',
    'confirm_password' => 'Confirm password',
    'save' => 'Save',
    'cancel' => 'Cancel',
    'continue' => 'Continue',
    'back' => 'Back',
    'confirm' => 'Confirm',
    'close' => 'Close',
    'something_went_wrong' => 'Something went wrong.',
    'show_password' => 'Show password',
    'hide_password' => 'Hide password',

    'breadcrumbs' => [
        'profile' => 'Profile settings',
        'security' => 'Security settings',
        'appearance' => 'Appearance settings',
        'blocked' => 'Blocked Members',
    ],

    'login' => [
        'title' => 'Log in to your account',
        'description' => 'Enter your email and password below to log in',
        'head' => 'Log in',
        'forgot_password' => 'Forgot your password?',
        'remember' => 'Remember me',
        'submit' => 'Log in',
        'no_account' => 'Don\'t have an account?',
        'sign_up' => 'Sign up',
        'request_to_join' => 'Request to join',
    ],

    'forgot_password' => [
        'title' => 'Forgot password',
        'description' => 'Enter your email to receive a password reset link',
        'submit' => 'Email password reset link',
        'return_to' => 'Or, return to',
        'log_in' => 'log in',
    ],

    'reset_password' => [
        'title' => 'Reset password',
        'description' => 'Please enter your new password below',
        'submit' => 'Reset password',
    ],

    'confirm_password' => [
        'title' => 'Confirm password',
        'description' => 'This is a secure area of the application. Please confirm your password before continuing.',
        'passkey' => 'Confirm with passkey',
        'passkey_loading' => 'Confirming...',
        'separator' => 'Or confirm with password',
        'submit' => 'Confirm password',
    ],

    'verify_email' => [
        'title' => 'Email verification',
        'description' => 'Please verify your email address by clicking on the link we just emailed to you.',
        'link_sent' => 'A new verification link has been sent to the email address you provided during registration.',
        'resend' => 'Resend verification email',
        'log_out' => 'Log out',
    ],

    'two_factor_challenge' => [
        'head' => 'Two-factor authentication',
        'code_title' => 'Authentication code',
        'code_description' => 'Enter the authentication code provided by your authenticator application.',
        'use_recovery_code' => 'login using a recovery code',
        'recovery_title' => 'Recovery code',
        'recovery_description' => 'Please confirm access to your account by entering one of your emergency recovery codes.',
        'use_code' => 'login using an authentication code',
        'recovery_placeholder' => 'Enter recovery code',
        'or_you_can' => 'or you can',
    ],

    'settings' => [
        'title' => 'Settings',
        'description' => 'Manage your profile and account settings',
        'nav' => [
            'profile' => 'Profile',
            'security' => 'Security',
            'appearance' => 'Appearance',
            'blocked' => 'Blocked Members',
        ],
    ],

    'profile' => [
        'title' => 'Profile settings',
        'heading' => 'Profile',
        'unverified' => 'Your email address is unverified.',
        'resend' => 'Click here to re-send the verification email.',
        'link_sent' => 'A new verification link has been sent to your email address.',
        'language' => 'Language',
        'language_default' => 'Instance default (:language)',
        'language_hint' => 'The chat, the Admin Panel and your emails use this language.',
    ],

    'delete' => [
        'title' => 'Delete account',
        'description' => 'Delete your account and all of its resources',
        'warning' => 'Warning',
        'warning_text' => 'Please proceed with caution, this cannot be undone.',
        'submit' => 'Delete account',
    ],

    'security' => [
        'title' => 'Security settings',
        'two_factor_required' => 'Two-factor authentication required',
        'two_factor_required_text' => 'Your account can open the Admin Panel. Set up two-factor authentication below before you continue there.',
        'password_title' => 'Update password',
        'password_description' => 'Ensure your account is using a long, random password to stay secure',
        'current_password' => 'Current password',
        'new_password' => 'New password',
    ],

    'appearance' => [
        'title' => 'Appearance settings',
        'description' => 'Update the appearance settings for your account',
        'light' => 'Light',
        'dark' => 'Dark',
        'system' => 'System',
    ],

    'two_factor' => [
        'title' => 'Two-factor authentication',
        'description' => 'Manage your two-factor authentication settings',
        'disabled_text' => 'When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.',
        'enabled_text' => 'You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.',
        'continue_setup' => 'Continue setup',
        'enable' => 'Enable 2FA',
        'disable' => 'Disable 2FA',
        'enabled_title' => 'Two-factor authentication enabled',
        'enabled_description' => 'Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.',
        'verify_title' => 'Verify authentication code',
        'verify_description' => 'Enter the 6-digit code from your authenticator app',
        'enable_title' => 'Enable two-factor authentication',
        'enable_description' => 'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app',
        'manual' => 'or, enter the code manually',
        'copy_key' => 'Copy setup key',
        'qr_failed' => 'Failed to fetch QR code',
        'key_failed' => 'Failed to fetch a setup key',
        'recovery_failed' => 'Failed to fetch recovery codes',
        'recovery' => [
            'title' => '2FA recovery codes',
            'description' => 'Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.',
            'show' => 'View recovery codes',
            'hide' => 'Hide recovery codes',
            'regenerate' => 'Regenerate codes',
            'hint' => 'Each recovery code can be used once to access your account and will be removed after use. If you need more, click :button above.',
        ],
    ],

    'passkeys' => [
        'title' => 'Passkeys',
        'description' => 'Manage your passkeys for passwordless sign-in',
        'none' => 'No passkeys yet',
        'none_hint' => 'Add a passkey to sign in without a password',
        'added' => 'Added :when',
        'last_used' => 'Last used :when',
        'remove' => 'Remove',
        'remove_title' => 'Remove passkey',
        'remove_description' => 'Are you sure you want to remove the ":name" passkey? You will no longer be able to use it to sign in.',
        'removing' => 'Removing...',
        'unsupported' => 'Passkeys are not supported in this browser.',
        'add' => 'Add passkey',
        'name' => 'Passkey name',
        'name_placeholder' => 'e.g., MacBook Pro, iPhone',
        'name_hint' => 'A name helps you identify this passkey later.',
        'default_name' => ':browser on :os',
        'registering' => 'Registering...',
        'register' => 'Register passkey',
        'sign_in' => 'Sign in with a passkey',
        'authenticating' => 'Authenticating...',
        'separator' => 'Or continue with email',
    ],

];
