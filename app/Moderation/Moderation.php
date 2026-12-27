<?php

namespace App\Moderation;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Events\MemberModerated;
use App\Http\Controllers\Chat\MessageController;
use App\Models\Invite;
use App\Models\Member;
use App\Models\Message;
use App\Models\ModerationLogEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deleting others' Messages, Timeouts and Bans, and lifting them. Each action
 * needs its Permission and a rank above the target's (so never against the Owner,
 * an equal or oneself), and writes a Moderation Log entry without content (ADR 0004).
 * Controllers and the Admin Panel ask may…() first and call the action after.
 */
class Moderation
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Deleting someone else's Message. The Deleted Member's Messages have no rank to beat.
     */
    public function mayDeleteMessage(Member $moderator, Message $message): bool
    {
        return $message->member_id !== $moderator->id
            && $this->authorisation->can($moderator, Permission::DeleteOthersMessages, $message->channel)
            && ($message->author === null || $this->authorisation->outranks($moderator, $message->author));
    }

    public function mayTimeout(Member $moderator, Member $target): bool
    {
        return $this->authorisation->can($moderator, Permission::TimeoutMembers)
            && $this->authorisation->outranks($moderator, $target);
    }

    public function mayBan(Member $moderator, Member $target): bool
    {
        return $this->authorisation->can($moderator, Permission::BanMembers)
            && $this->authorisation->outranks($moderator, $target);
    }

    /**
     * The content is erased for good; the log keeps only who deleted whose Message.
     */
    public function deleteMessage(Member $moderator, Message $message, ?string $reason = null): void
    {
        DB::transaction(function () use ($moderator, $message, $reason): void {
            $author = $message->member_id;
            $message->delete();
            $this->log($moderator, $author, ModerationAction::DeleteMessage, $reason);
        });
    }

    public function timeout(Member $moderator, Member $target, CarbonInterface $until, ?string $reason = null): void
    {
        DB::transaction(function () use ($moderator, $target, $until, $reason): void {
            $target->forceFill(['timeout_until' => $until])->save();
            $this->log($moderator, $target->id, ModerationAction::Timeout, $reason, $until);
        });

        MessageController::broadcast(new MemberModerated($target->id));
    }

    public function liftTimeout(Member $moderator, Member $target): void
    {
        DB::transaction(function () use ($moderator, $target): void {
            $target->forceFill(['timeout_until' => null])->save();
            $this->log($moderator, $target->id, ModerationAction::LiftTimeout);
        });

        MessageController::broadcast(new MemberModerated($target->id));
    }

    /**
     * Locks the account, revokes the Member's Invites and ends their sessions,
     * including "remember me" logins. Requests still under way are turned away by
     * the LogOutBannedMembers middleware.
     */
    public function ban(Member $moderator, Member $target, ?string $reason = null): void
    {
        DB::transaction(function () use ($moderator, $target, $reason): void {
            $target->forceFill([
                'banned_at' => now(),
                'timeout_until' => null,
                'remember_token' => Str::random(60),
            ])->save();

            Invite::query()->createdBy($target)->whereNull('revoked_at')->get()->each(fn (Invite $invite) => $invite->revoke());
            $this->endSessions($target);
            $this->log($moderator, $target->id, ModerationAction::Ban, $reason);
        });

        // An open tab reloads, finds itself logged out and leaves.
        MessageController::broadcast(new MemberModerated($target->id));
    }

    /**
     * The account opens again. Revoked Invites stay revoked.
     */
    public function liftBan(Member $moderator, Member $target): void
    {
        DB::transaction(function () use ($moderator, $target): void {
            $target->forceFill(['banned_at' => null])->save();
            $this->log($moderator, $target->id, ModerationAction::LiftBan);
        });
    }

    private function endSessions(Member $target): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $target->id)
                ->delete();
        }
    }

    private function log(Member $actor, ?int $targetId, ModerationAction $action, ?string $reason = null, ?CarbonInterface $until = null): void
    {
        $entry = new ModerationLogEntry;
        $entry->actor_id = $actor->id;
        $entry->target_id = $targetId;
        $entry->action = $action;
        $entry->reason = $reason === null || trim($reason) === '' ? null : trim($reason);
        $entry->until = $until;
        $entry->save();
    }
}
