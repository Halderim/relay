<?php

namespace App\Members;

use App\Chat\DirectConversationMembership;
use App\Models\Attachment;
use App\Models\DataExport;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use LogicException;

/**
 * Deleting an account (ADR 0004). The profile, email, avatar, Attachments,
 * exports, a pending password reset and sessions are always erased. The Messages are either kept under
 * the Deleted Member author (the default) or deleted. The Owner must hand over
 * ownership first.
 */
class AccountDeletion
{
    public function __construct(
        private readonly Sessions $sessions,
        private readonly DirectConversationMembership $membership,
    ) {}

    public function delete(Member $member, bool $keepMessages = true): void
    {
        if ($member->isOwner()) {
            throw new LogicException('The Owner hands over ownership before deleting their account.');
        }

        DB::transaction(function () use ($member, $keepMessages): void {
            // Under the lock adding and leaving take, so nobody is added to a
            // conversation this deletion turns into an archive or erases.
            $this->membership->leaveAll($member);

            $messages = Message::query()->where('member_id', $member->id);

            if ($keepMessages) {
                // The files go either way; Messages left without any text go with them.
                Attachment::query()->whereIn('message_id', (clone $messages)->select('id'))->each(fn (Attachment $attachment) => $attachment->delete());
                (clone $messages)->where('body', '')->each(fn (Message $message) => $message->delete());
            } else {
                $messages->each(fn (Message $message) => $message->delete());
            }

            DataExport::query()->where('member_id', $member->id)->each(fn (DataExport $export) => $export->delete());

            // The reset token is keyed by the email, which must not outlive the account.
            Password::broker()->deleteToken($member);

            // Runs once the deletion is committed (Sessions::end).
            $this->sessions->end($member->id);

            // The database keeps the remaining Messages under no author (the
            // Deleted Member) and drops Roles, Reactions, read markers, Blocks and
            // Invites; the avatar file goes in Member::deleted.
            $member->delete();
        });
    }
}
