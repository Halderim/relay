<?php

namespace App\Console\Commands;

use App\Joining\JoinRequestStatus;
use App\Models\JoinRequest;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Console\Command;

class PruneJoinRequests extends Command
{
    protected $signature = 'join-requests:prune';

    protected $description = 'Erase rejected Join Requests older than the retention Setting';

    public function handle(Settings $settings): int
    {
        $days = $settings->int(Setting::JoinRequestRetentionDays);

        $erased = JoinRequest::query()
            ->where('status', JoinRequestStatus::Rejected)
            ->where('decided_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Erased {$erased} rejected Join Requests.");

        return self::SUCCESS;
    }
}
