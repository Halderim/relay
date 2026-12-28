<?php

namespace App\Chat;

/**
 * Sends broadcast events to Reverb. The change is stored either way; a Reverb
 * outage only costs live delivery, and the acting Member's own view is updated
 * from the response.
 */
class LiveUpdates
{
    /**
     * The pending broadcast is sent when it is destructed, so it must not outlive the closure.
     */
    public static function send(object $event): void
    {
        rescue(function () use ($event): void {
            broadcast($event);
        });
    }
}
