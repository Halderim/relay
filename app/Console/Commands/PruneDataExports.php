<?php

namespace App\Console\Commands;

use App\Models\DataExport;
use Illuminate\Console\Command;

class PruneDataExports extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Erase data exports that have expired, and exports that never finished';

    public function handle(): int
    {
        $expired = DataExport::query()
            ->where(fn ($query) => $query
                ->where('completed_at', '<', now()->subDays(DataExport::keepDays()))
                // A pending or failed export older than a day won't finish any more.
                ->orWhere(fn ($query) => $query->whereNull('completed_at')->where('created_at', '<', now()->subDay())))
            ->get();

        $expired->each(fn (DataExport $export) => $export->delete());
        $this->info("Erased {$expired->count()} data exports.");

        return self::SUCCESS;
    }
}
