<?php

return [
    'username' => 'Benutzername',
    'username_hint' => 'Kleinbuchstaben, Ziffern und Unterstriche. Andere erwähnen dich mit @benutzername.',
    'display_name' => 'Anzeigename',
    'display_name_hint' => 'Wird neben deinen Nachrichten angezeigt. Er muss nicht eindeutig sein.',
    'profile_description' => 'Ändere deinen Benutzernamen, Anzeigenamen und deine E-Mail-Adresse',
    'avatar' => 'Avatar',
    'avatar_hint' => 'Ein JPG-, PNG-, GIF- oder WebP-Bild bis :max MB. Es wird quadratisch zugeschnitten.',
    'avatar_upload' => 'Avatar hochladen',
    'avatar_replace' => 'Avatar ersetzen',
    'avatar_remove' => 'Avatar entfernen',
    'avatar_updated' => 'Avatar aktualisiert.',
    'avatar_removed' => 'Avatar entfernt.',
    'avatar_unreadable' => 'Das Bild konnte nicht gelesen werden. Versuch es mit einer anderen Datei.',

    'ownership' => [
        'hand_over' => 'Zum Owner machen',
        'hand_over_description' => ':member wird Owner und erhält alle Berechtigungen. Du behältst nur deine Rollen und kannst die Eigentümerschaft nicht selbst zurückholen. Bestätige mit deinem Passwort.',
        'handed_over' => ':member ist jetzt Owner.',
        'not_owner' => 'Nur der Owner kann die Eigentümerschaft übergeben.',
        'cannot_receive' => 'Nur ein bestätigtes Mitglied, das nicht gesperrt ist, kann Owner werden.',
        'password' => 'Dein Passwort',
    ],

    'deletion' => [
        'owner_first' => 'Als Owner musst du die Eigentümerschaft im Admin-Bereich an ein anderes Mitglied übergeben, bevor du dein Konto löschen kannst.',
        'deleted' => 'Dein Konto wurde gelöscht.',
        'confirm_title' => 'Möchtest du dein Konto wirklich löschen?',
        'confirm_description' => 'Dein Profil, deine E-Mail-Adresse, dein Avatar und deine Anhänge werden endgültig gelöscht. Gib zur Bestätigung dein Passwort ein.',
        'messages' => 'Deine Nachrichten',
        'keep_messages' => 'Behalten, angezeigt als von :member geschrieben, damit Unterhaltungen lesbar bleiben.',
        'deleted_member' => 'Gelöschtes Mitglied',
        'delete_messages' => 'Ebenfalls alle löschen.',
    ],

    'export' => [
        'title' => 'Deine Daten exportieren',
        'description' => 'Lade dein Profil und alle Nachrichten, die du geschrieben hast, als JSON-Datei herunter. Sie wird im Hintergrund erstellt und :days Tage lang aufbewahrt.',
        'start' => 'Export vorbereiten',
        'again' => 'Neuen Export vorbereiten',
        'pending' => 'Dein Export wird vorbereitet …',
        'ready' => 'Dein Export ist fertig und bis :date verfügbar.',
        'download' => 'Herunterladen',
        'failed' => 'Der Export ist fehlgeschlagen. Versuch es noch einmal.',
        'started' => 'Dein Export wird vorbereitet. Er erscheint hier, sobald er fertig ist.',
    ],
];
