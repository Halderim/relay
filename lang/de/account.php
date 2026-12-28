<?php

// Account screens: logging in, password reset, settings, two-factor
// authentication and passkeys.
return [
    'email' => 'E-Mail',
    'email_address' => 'E-Mail-Adresse',
    'email_placeholder' => 'name@beispiel.de',
    'password' => 'Passwort',
    'confirm_password' => 'Passwort bestätigen',
    'save' => 'Speichern',
    'cancel' => 'Abbrechen',
    'continue' => 'Weiter',
    'back' => 'Zurück',
    'confirm' => 'Bestätigen',
    'close' => 'Schließen',
    'something_went_wrong' => 'Etwas ist schiefgelaufen.',
    'show_password' => 'Passwort anzeigen',
    'hide_password' => 'Passwort verbergen',

    'breadcrumbs' => [
        'profile' => 'Profileinstellungen',
        'security' => 'Sicherheitseinstellungen',
        'appearance' => 'Darstellung',
        'blocked' => 'Blockierte Mitglieder',
    ],

    'login' => [
        'title' => 'Bei deinem Konto anmelden',
        'description' => 'Gib unten deine E-Mail-Adresse und dein Passwort ein, um dich anzumelden',
        'head' => 'Anmelden',
        'forgot_password' => 'Passwort vergessen?',
        'remember' => 'Angemeldet bleiben',
        'submit' => 'Anmelden',
        'no_account' => 'Noch kein Konto?',
        'sign_up' => 'Registrieren',
        'request_to_join' => 'Beitritt anfragen',
    ],

    'forgot_password' => [
        'title' => 'Passwort vergessen',
        'description' => 'Gib deine E-Mail-Adresse ein, um einen Link zum Zurücksetzen deines Passworts zu erhalten',
        'submit' => 'Link zum Zurücksetzen senden',
        'return_to' => 'Oder zurück zur',
        'log_in' => 'Anmeldung',
    ],

    'reset_password' => [
        'title' => 'Passwort zurücksetzen',
        'description' => 'Gib unten dein neues Passwort ein',
        'submit' => 'Passwort zurücksetzen',
    ],

    'confirm_password' => [
        'title' => 'Passwort bestätigen',
        'description' => 'Dies ist ein geschützter Bereich. Bitte bestätige dein Passwort, bevor du fortfährst.',
        'passkey' => 'Mit Passkey bestätigen',
        'passkey_loading' => 'Wird bestätigt …',
        'separator' => 'Oder mit Passwort bestätigen',
        'submit' => 'Passwort bestätigen',
    ],

    'verify_email' => [
        'title' => 'E-Mail-Bestätigung',
        'description' => 'Bitte bestätige deine E-Mail-Adresse über den Link, den wir dir gerade geschickt haben.',
        'link_sent' => 'Ein neuer Bestätigungslink wurde an die E-Mail-Adresse geschickt, die du bei der Registrierung angegeben hast.',
        'resend' => 'Bestätigungs-E-Mail erneut senden',
        'log_out' => 'Abmelden',
    ],

    'two_factor_challenge' => [
        'head' => 'Zwei-Faktor-Authentifizierung',
        'code_title' => 'Authentifizierungscode',
        'code_description' => 'Gib den Authentifizierungscode aus deiner Authenticator-App ein.',
        'use_recovery_code' => 'dich mit einem Wiederherstellungscode anmelden',
        'recovery_title' => 'Wiederherstellungscode',
        'recovery_description' => 'Bestätige den Zugriff auf dein Konto mit einem deiner Wiederherstellungscodes.',
        'use_code' => 'dich mit einem Authentifizierungscode anmelden',
        'recovery_placeholder' => 'Wiederherstellungscode eingeben',
        'or_you_can' => 'oder du kannst',
    ],

    'settings' => [
        'title' => 'Einstellungen',
        'description' => 'Verwalte dein Profil und deine Kontoeinstellungen',
        'nav' => [
            'profile' => 'Profil',
            'security' => 'Sicherheit',
            'appearance' => 'Darstellung',
            'blocked' => 'Blockierte Mitglieder',
        ],
    ],

    'profile' => [
        'title' => 'Profileinstellungen',
        'heading' => 'Profil',
        'unverified' => 'Deine E-Mail-Adresse ist noch nicht bestätigt.',
        'resend' => 'Klicke hier, um die Bestätigungs-E-Mail erneut zu senden.',
        'link_sent' => 'Ein neuer Bestätigungslink wurde an deine E-Mail-Adresse geschickt.',
        'language' => 'Sprache',
        'language_default' => 'Standard der Instanz (:language)',
        'language_hint' => 'Der Chat, der Admin-Bereich und deine E-Mails verwenden diese Sprache.',
    ],

    'delete' => [
        'title' => 'Konto löschen',
        'description' => 'Lösche dein Konto und alle zugehörigen Daten',
        'warning' => 'Achtung',
        'warning_text' => 'Bitte sei vorsichtig, das kann nicht rückgängig gemacht werden.',
        'submit' => 'Konto löschen',
    ],

    'security' => [
        'title' => 'Sicherheitseinstellungen',
        'two_factor_required' => 'Zwei-Faktor-Authentifizierung erforderlich',
        'two_factor_required_text' => 'Dein Konto hat Zugriff auf den Admin-Bereich. Richte unten die Zwei-Faktor-Authentifizierung ein, bevor du dort weitermachst.',
        'password_title' => 'Passwort ändern',
        'password_description' => 'Verwende ein langes, zufälliges Passwort, damit dein Konto sicher bleibt',
        'current_password' => 'Aktuelles Passwort',
        'new_password' => 'Neues Passwort',
    ],

    'appearance' => [
        'title' => 'Darstellung',
        'description' => 'Passe die Darstellung für dein Konto an',
        'light' => 'Hell',
        'dark' => 'Dunkel',
        'system' => 'System',
    ],

    'two_factor' => [
        'title' => 'Zwei-Faktor-Authentifizierung',
        'description' => 'Verwalte deine Einstellungen zur Zwei-Faktor-Authentifizierung',
        'disabled_text' => 'Wenn du die Zwei-Faktor-Authentifizierung aktivierst, wirst du bei der Anmeldung nach einem sicheren Code gefragt. Diesen Code erhältst du von einer TOTP-fähigen App auf deinem Smartphone.',
        'enabled_text' => 'Bei der Anmeldung wirst du nach einem sicheren, zufälligen Code gefragt, den du in der TOTP-fähigen App auf deinem Smartphone findest.',
        'continue_setup' => 'Einrichtung fortsetzen',
        'enable' => '2FA aktivieren',
        'disable' => '2FA deaktivieren',
        'enabled_title' => 'Zwei-Faktor-Authentifizierung aktiviert',
        'enabled_description' => 'Die Zwei-Faktor-Authentifizierung ist jetzt aktiviert. Scanne den QR-Code oder gib den Einrichtungsschlüssel in deiner Authenticator-App ein.',
        'verify_title' => 'Authentifizierungscode bestätigen',
        'verify_description' => 'Gib den 6-stelligen Code aus deiner Authenticator-App ein',
        'enable_title' => 'Zwei-Faktor-Authentifizierung aktivieren',
        'enable_description' => 'Scanne zum Abschluss den QR-Code oder gib den Einrichtungsschlüssel in deiner Authenticator-App ein',
        'manual' => 'oder gib den Code manuell ein',
        'copy_key' => 'Einrichtungsschlüssel kopieren',
        'qr_failed' => 'Der QR-Code konnte nicht geladen werden',
        'key_failed' => 'Der Einrichtungsschlüssel konnte nicht geladen werden',
        'recovery_failed' => 'Die Wiederherstellungscodes konnten nicht geladen werden',
        'recovery' => [
            'title' => '2FA-Wiederherstellungscodes',
            'description' => 'Mit Wiederherstellungscodes kommst du wieder in dein Konto, wenn du dein 2FA-Gerät verlierst. Bewahre sie in einem sicheren Passwortmanager auf.',
            'show' => 'Wiederherstellungscodes anzeigen',
            'hide' => 'Wiederherstellungscodes verbergen',
            'regenerate' => 'Codes neu erzeugen',
            'hint' => 'Jeder Wiederherstellungscode kann einmal zur Anmeldung verwendet werden und wird danach entfernt. Wenn du mehr brauchst, klicke oben auf :button.',
        ],
    ],

    'passkeys' => [
        'title' => 'Passkeys',
        'description' => 'Verwalte deine Passkeys für die Anmeldung ohne Passwort',
        'none' => 'Noch keine Passkeys',
        'none_hint' => 'Füge einen Passkey hinzu, um dich ohne Passwort anzumelden',
        'added' => 'Hinzugefügt :when',
        'last_used' => 'Zuletzt verwendet :when',
        'remove' => 'Entfernen',
        'remove_title' => 'Passkey entfernen',
        'remove_description' => 'Möchtest du den Passkey „:name“ wirklich entfernen? Du kannst dich dann nicht mehr damit anmelden.',
        'removing' => 'Wird entfernt …',
        'unsupported' => 'Passkeys werden in diesem Browser nicht unterstützt.',
        'add' => 'Passkey hinzufügen',
        'name' => 'Name des Passkeys',
        'name_placeholder' => 'z. B. MacBook Pro, iPhone',
        'name_hint' => 'Ein Name hilft dir, diesen Passkey später wiederzuerkennen.',
        'default_name' => ':browser auf :os',
        'registering' => 'Wird registriert …',
        'register' => 'Passkey registrieren',
        'sign_in' => 'Mit Passkey anmelden',
        'authenticating' => 'Wird angemeldet …',
        'separator' => 'Oder weiter mit E-Mail',
    ],

];
