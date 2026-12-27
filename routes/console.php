<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily: an export is offered for DataExport::KEEP_DAYS days, then erased (ADR 0004).
Schedule::command('exports:prune')->daily()->withoutOverlapping();

// Daily: rejected Join Requests are kept for the retention Setting, then erased (ADR 0004).
Schedule::command('join-requests:prune')->daily()->withoutOverlapping();
