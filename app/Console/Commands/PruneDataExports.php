<?php

namespace App\Console\Commands;

use App\Models\DataExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneDataExports extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Erase data exports that have expired, exports that never finished, and files no export points at';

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

        $orphans = $this->orphanedFiles();
        Storage::disk(DataExport::DISK)->delete($orphans);
        $this->info('Erased '.count($orphans).' orphaned export files.');

        return self::SUCCESS;
    }

    /**
     * Files under exports/ that no export points at, such as one left by a crashed
     * job. Only those older than the retention, so a file being written right now
     * (recorded only once it is complete) is never touched.
     *
     * @return list<string>
     */
    private function orphanedFiles(): array
    {
        $disk = Storage::disk(DataExport::DISK);
        $known = DataExport::query()->whereNotNull('path')->pluck('path')->flip();
        $cutoff = now()->subDays(DataExport::keepDays())->getTimestamp();

        return array_values(array_filter(
            $disk->allFiles('exports'),
            fn (string $file): bool => ! $known->has($file) && $disk->lastModified($file) < $cutoff,
        ));
    }
}
