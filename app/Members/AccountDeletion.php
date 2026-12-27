<?php

namespace App\Members;

use App\Models\Attachment;
use App\Models\DataExport;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deleting an account (ADR 0004). The profile, email, avatar, Attachments,
 * exports and sessions are always erased. The Messages are either kept under
 * the Deleted Member author (the default) or deleted. The Owner must hand over
 * ownership first.
 */
class AccountDeletion
{
    public function delete(Member $member, bool $keepMessages = true): void
    {
        if ($member->isOwner()) {
            throw new LogicException('The Owner hands over ownership before deleting their account.');
        }

        DB::transaction(function () use ($member, $keepMessages): void {
            $directIds = $member->directConversations()->pluck('direct_conversations.id');
            $messages = Message::query()->where('member_id', $member->id);

            if ($keepMessages) {
                // The files go either way; Messages left without any text go with them.
                Attachment::query()->whereIn('message_id', (clone $messages)->select('id'))->each(fn (Attachment $attachment) => $attachment->delete());
                (clone $messages)->where('body', '')->each(fn (Message $message) => $message->delete());
            } else {
                $messages->each(fn (Message $message) => $message->delete());
            }

            DataExport::query()->where('member_id', $member->id)->each(fn (DataExport $export) => $export->delete());

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $member->id)
                    ->delete();
            }

            // The database keeps the remaining Messages under no author (the
            // Deleted Member) and drops Roles, Reactions, read markers, Blocks,
            // Invites and Direct Conversation places; the avatar file goes in
            // Member::deleted.
            $member->delete();

            // A Direct Conversation nobody is left in goes too, like the last one leaving it.
            DirectConversation::query()
                ->whereKey($directIds)
                ->doesntHave('participants')
                ->each(fn (DirectConversation $conversation) => $conversation->delete());
        });
    }
}
