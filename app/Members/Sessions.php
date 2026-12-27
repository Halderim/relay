<?php

namespace App\Members;

use Illuminate\Support\Facades\DB;

/**
 * A Member's logged-in sessions. Banning and account deletion end them, so other
 * devices are logged out at once.
 */
class Sessions
{
    /**
     * Only the database driver can find a Member's sessions; with another driver
     * the Ban or deletion still takes effect on the next request.
     */
    public function end(int $memberId): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $memberId)
                ->delete();
        }
    }
}
