<?php

namespace App\Chat;

use App\Events\DirectConversationJoined;
use App\Events\ParticipantsChanged;
use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who is in a Direct Conversation: starting one, adding to it, leaving it, and
 * leaving them all when an account is deleted. Every change to the participants
 * takes the conversation's row lock, so the rules hold under concurrent requests:
 * at most ten, an archive (one left) is never revived, and the last one out
 * erases the conversation (ADR 0004).
 *
 * Who may act (Permissions, Blocks, Bans) is checked by the caller beforehand;
 * this module re-checks only what can change between that check and the lock.
 */
class DirectConversationMembership
{
    /**
     * A new conversation of the starter and the others; the others are told.
     *
     * @param  Collection<int, Member>  $others
     */
    public function start(Member $starter, Collection $others): DirectConversation
    {
        $conversation = DB::transaction(function () use ($starter, $others): DirectConversation {
            $conversation = DirectConversation::query()->forceCreate(['last_message_at' => now()]);
            $this->attach($conversation, $others->push($starter));

            return $conversation;
        });

        LiveUpdates::send(new DirectConversationJoined($others->reject(fn (Member $m): bool => $m->id === $starter->id)->pluck('id')->all(), $conversation->id));

        return $conversation;
    }

    /**
     * The actor adds Members; those already in it are left as they are. The added
     * are told, and everyone sees the new participant list.
     *
     * @param  Collection<int, Member>  $added
     *
     * @throws ValidationException when it became an archive or would pass ten
     */
    public function add(DirectConversation $conversation, Member $actor, Collection $added): void
    {
        DB::transaction(function () use ($conversation, $actor, $added): void {
            // Erased after the policy check: nothing to add to.
            abort_if($this->lock(collect([$conversation->id]))->isEmpty(), 404);
            $current = $conversation->participants()->pluck('members.id');

            // They left, say in another tab, after the policy check: only participants add.
            abort_unless($current->contains($actor->id), 403);

            // Everyone else left after the policy check: an archive stays one.
            if ($current->count() < 2) {
                throw ValidationException::withMessages(['member_ids' => __('chat.direct_archived_add')]);
            }

            $new = $added->reject(fn (Member $m): bool => $current->contains($m->id));

            if ($current->count() + $new->count() > DirectConversation::MAX_PARTICIPANTS) {
                throw ValidationException::withMessages([
                    'member_ids' => __('chat.direct_too_many', ['max' => DirectConversation::MAX_PARTICIPANTS]),
                ]);
            }

            $this->attach($conversation, $new);
        });

        $current = $conversation->participants()->pluck('members.id');
        LiveUpdates::send(new DirectConversationJoined($added->pluck('id')->intersect($current)->values()->all(), $conversation->id));
        LiveUpdates::send(new ParticipantsChanged($conversation));
    }

    /**
     * The Member leaves for good. Returns whether that erased the conversation;
     * if not, the others see the new participant list.
     */
    public function leave(DirectConversation $conversation, Member $member): bool
    {
        $erased = DB::transaction(function () use ($conversation, $member): bool {
            $this->lock(collect([$conversation->id]));

            return $this->detach($member, collect([$conversation->id])) !== [];
        });

        if (! $erased) {
            LiveUpdates::send(new ParticipantsChanged($conversation));
        }

        return $erased;
    }

    /**
     * The Member leaves every Direct Conversation, as account deletion does. Meant
     * to run inside the deletion's transaction: the others are told once it commits.
     */
    public function leaveAll(Member $member): void
    {
        $ids = $member->directConversations()->pluck('direct_conversations.id');
        $this->lock($ids);
        $erased = $this->detach($member, $ids);
        $remaining = $ids->diff($erased)->values();

        // Those left behind see the Member go; with one left, their open page turns read-only.
        DB::afterCommit(fn () => DirectConversation::query()->whereKey($remaining)->each(
            fn (DirectConversation $conversation) => LiveUpdates::send(new ParticipantsChanged($conversation)),
        ));
    }

    /**
     * The row lock every change to the participants takes. In id order, so two
     * requests locking several conversations can't deadlock.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, int> the ids that still exist
     */
    private function lock(Collection $ids): Collection
    {
        return DirectConversation::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * @param  Collection<int, Member>  $members
     */
    private function attach(DirectConversation $conversation, Collection $members): void
    {
        $conversation->participants()->attach(
            $members->mapWithKeys(fn (Member $member): array => [$member->id => ['joined_at' => now()]])->all(),
        );
    }

    /**
     * Take the Member out of the conversations, with their read markers, and
     * erase those nobody is left in. Returns the ids erased.
     *
     * @param  Collection<int, int>  $ids
     * @return list<int>
     */
    private function detach(Member $member, Collection $ids): array
    {
        $member->directConversations()->detach($ids->all());
        DB::table('read_markers')->where('member_id', $member->id)->whereIn('direct_conversation_id', $ids)->delete();

        $empty = DirectConversation::query()->whereKey($ids)->doesntHave('participants')->get();
        $empty->each(fn (DirectConversation $conversation) => $conversation->delete());

        return array_values($empty->map(fn (DirectConversation $conversation): int => $conversation->id)->all());
    }
}
