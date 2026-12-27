<?php

return [
    'banned' => 'Dieses Konto ist gesperrt.',
    'timed_out' => ':member ist im Timeout.',
    'banned_member' => ':member ist gesperrt.',
    'timeout_lifted' => 'Das Timeout von :member ist aufgehoben.',
    'ban_lifted' => 'Die Sperre von :member ist aufgehoben.',
    'in_timeout_until' => 'Du bist bis :time im Timeout. Du kannst lesen, aber nicht schreiben oder reagieren.',

    'log' => 'Moderationsprotokoll',
    'log_entry' => 'Eintrag im Moderationsprotokoll',
    'time' => 'Zeit',
    'action' => 'Aktion',
    'actor' => 'Von',
    'target' => 'Mitglied',
    'reason' => 'Grund',
    'until' => 'Bis',
    'deleted_member' => 'Gelöschtes Mitglied',

    'actions' => [
        'delete_message' => 'Nachricht gelöscht',
        'timeout' => 'Timeout',
        'lift_timeout' => 'Timeout aufgehoben',
        'ban' => 'Sperre',
        'lift_ban' => 'Sperre aufgehoben',
    ],

    'status' => 'Status',
    'status_banned' => 'Gesperrt',
    'status_timeout' => 'Timeout bis :time',
    'lift_timeout' => 'Timeout aufheben',
    'lift_ban' => 'Sperre aufheben',
    'lift_timeout_description' => ':member kann sofort wieder schreiben und reagieren.',
    'lift_ban_description' => ':member kann sich wieder anmelden. Widerrufene Einladungen bleiben widerrufen.',

    // Chat-Client
    'moderate' => 'Moderieren',
    'timeout_member' => 'Timeout…',
    'ban_member' => 'Sperren…',
    'timeout_title' => ':member ins Timeout schicken',
    'timeout_description' => 'Das Mitglied kann weiter lesen, aber bis zum Ende des Timeouts weder schreiben noch reagieren.',
    'ban_title' => ':member sperren',
    'ban_description' => 'Das Konto wird gesperrt, die Einladungen des Mitglieds werden widerrufen und es wird überall abgemeldet.',
    'duration' => 'Dauer',
    'durations' => [
        '10m' => '10 Minuten',
        '1h' => '1 Stunde',
        '1d' => '1 Tag',
        '1w' => '1 Woche',
        'custom' => 'Bis…',
    ],
    'reason_optional' => 'Grund (optional, wird im Moderationsprotokoll festgehalten)',
    'delete_reason_prompt' => 'Diese Nachricht endgültig löschen? Du kannst einen Grund für das Moderationsprotokoll angeben (optional).',
];
