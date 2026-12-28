<?php

namespace App\Members;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;

/**
 * A Member's logged-in sessions. Banning and account deletion end them, so other
 * devices are logged out at once (spec: a Ban ends "active sessions").
 *
 * The database driver can find a Member's sessions by user_id. The Redis driver,
 * which the Compose stack uses, can't, so every session a Member uses is listed
 * in the cache (TrackMemberSessions) and ended through the session handler.
 */
class Sessions
{
    /** Older ids are dropped; a session that old has expired or been replaced long ago. */
    private const MAX_REMEMBERED = 20;

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly CacheFactory $cache,
    ) {}

    /**
     * Note that the Member is using this session.
     */
    public function remember(int $memberId, string $sessionId): void
    {
        $ids = $this->ids($memberId);

        if (in_array($sessionId, $ids, true)) {
            return;
        }

        $ids[] = $sessionId;
        $this->cache->store()->forever($this->key($memberId), array_slice($ids, -self::MAX_REMEMBERED));
    }

    /**
     * The sessions the Member was seen using; some may have ended already.
     *
     * @return list<string>
     */
    public function ids(int $memberId): array
    {
        /** @var list<string> $ids */
        $ids = $this->cache->store()->get($this->key($memberId), []);

        return $ids;
    }

    /**
     * Ends every session of the Member. Inside a transaction this waits for the
     * commit: under Redis a destroyed session can't be rolled back, so a Ban or
     * account deletion that fails must not log the Member out.
     */
    public function end(int $memberId): void
    {
        DB::afterCommit(function () use ($memberId): void {
            // The database driver can also find sessions the list doesn't hold:
            // ones from before the list existed, or whose id dropped off it.
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $memberId)
                    ->delete();
            }

            $handler = $this->sessions->driver()->getHandler();

            foreach ($this->ids($memberId) as $sessionId) {
                $handler->destroy($sessionId);
            }

            $this->cache->store()->forget($this->key($memberId));
        });
    }

    private function key(int $memberId): string
    {
        return 'member-sessions:'.$memberId;
    }
}
