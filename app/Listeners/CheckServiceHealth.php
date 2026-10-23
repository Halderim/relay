<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class CheckServiceHealth
{
    /**
     * Fail the health check when the database or Redis cannot be reached.
     */
    public function handle(DiagnosingHealth $event): void
    {
        DB::connection()->getPdo();

        Redis::connection()->ping();
    }
}
