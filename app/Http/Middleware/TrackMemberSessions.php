<?php

namespace App\Http\Middleware;

use App\Members\Sessions;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lists the session a logged-in Member uses, so a Ban or account deletion can end
 * it with any session driver (App\Members\Sessions). Runs after the request, so a
 * session regenerated at login is the one listed.
 */
class TrackMemberSessions
{
    /** The session id last listed, so each session is written to the list once. */
    private const TRACKED = 'tracked_session_id';

    public function __construct(private readonly Sessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $member = $request->user();

        if ($member instanceof Member && $request->hasSession()) {
            $session = $request->session();

            if ($session->get(self::TRACKED) !== $session->getId()) {
                $this->sessions->remember($member->id, $session->getId());
                $session->put(self::TRACKED, $session->getId());
            }
        }

        return $response;
    }
}
