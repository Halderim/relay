<?php

namespace App\Http\Controllers\Chat;

use App\Access\AccessChanges;
use App\Chat\ConversationPage;
use App\Chat\LiveUpdates;
use App\Events\DirectConversationJoined;
use App\Events\ParticipantsChanged;
use App\Http\Controllers\Controller;
use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DirectConversationController extends Controller
{
    public function show(Request $request, DirectConversation $conversation, ConversationPage $page): Response
    {
        Gate::authorize('view', $conversation);

        /** @var Member $member */
        $member = $request->user();
        $conversation->load('participants');

        return Inertia::render('direct/Show', [
            ...$page->props($conversation, $member, $request->integer('message') ?: null),
            'direct' => [
                'id' => $conversation->id,
                'title' => $conversation->titleFor($member),
            ],
            'archived' => $conversation->isArchived(),
            'canAddParticipants' => $conversation->participants->count() < DirectConversation::MAX_PARTICIPANTS
                && Gate::allows('addParticipants', $conversation),
            'maxParticipants' => DirectConversation::MAX_PARTICIPANTS,
        ]);
    }

    /**
     * Start a Direct Conversation with one or more Members. With exactly one other
     * Member, an existing conversation of just the two of them is reused.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', DirectConversation::class);

        /** @var Member $starter */
        $starter = $request->user();
        $others = $this->members($request, $starter, DirectConversation::MAX_PARTICIPANTS - 1);
        $this->refuseUnavailable($others);
        $this->refuseBlocked($starter, $others);

        if ($others->count() === 1 && ($existing = $this->pairWith($starter, $others->first())) !== null) {
            return to_route('direct.show', $existing);
        }

        $conversation = DB::transaction(function () use ($starter, $others): DirectConversation {
            $conversation = DirectConversation::query()->forceCreate(['last_message_at' => now()]);
            $conversation->participants()->attach(
                $others->push($starter)->mapWithKeys(fn (Member $member): array => [$member->id => ['joined_at' => now()]])->all(),
            );

            return $conversation;
        });

        LiveUpdates::send(new DirectConversationJoined($others->reject(fn (Member $m): bool => $m->id === $starter->id)->pluck('id')->all(), $conversation->id));

        return to_route('direct.show', $conversation);
    }

    /**
     * A participant who may start Direct Conversations adds others, as long as
     * the conversation stays within ten.
     */
    public function addParticipants(Request $request, DirectConversation $conversation): RedirectResponse
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('addParticipants', $conversation);

        /** @var Member $member */
        $member = $request->user();
        $added = $this->members($request, $member, DirectConversation::MAX_PARTICIPANTS);
        // Bringing someone into a conversation is starting one with them, so the
        // same Members are refused. Those already in it are left as they are.
        $newcomers = $added->reject(fn (Member $m): bool => $conversation->hasParticipant($m));
        $this->refuseUnavailable($newcomers);
        $this->refuseBlocked($member, $newcomers);

        DB::transaction(function () use ($conversation, $added, $member): void {
            // Locked, so two participants adding at once can't pass ten together,
            // and leaving or deleting an account (which take the same lock) can't
            // slip in between.
            $locked = DirectConversation::query()->whereKey($conversation->id)->lockForUpdate()->first();
            abort_if($locked === null, 404);
            $current = $conversation->participants()->pluck('members.id');

            // They left, say in another tab, after the policy check: only participants add.
            abort_unless($current->contains($member->id), 403);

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

            $conversation->participants()->attach($new->mapWithKeys(fn (Member $m): array => [$m->id => ['joined_at' => now()]])->all());
        });

        $current = $conversation->participants()->pluck('members.id');
        LiveUpdates::send(new DirectConversationJoined($added->pluck('id')->intersect($current)->values()->all(), $conversation->id));
        LiveUpdates::send(new ParticipantsChanged($conversation));

        return to_route('direct.show', $conversation);
    }

    /**
     * Leave for good. The last one out erases the conversation (ADR 0004).
     */
    public function leave(Request $request, DirectConversation $conversation, AccessChanges $access): RedirectResponse
    {
        Gate::authorize('view', $conversation);
        Gate::authorize('leave', $conversation);

        /** @var Member $member */
        $member = $request->user();

        // The same lock as adding, so nobody is added to a conversation that just emptied.
        $erased = DB::transaction(function () use ($conversation, $member): bool {
            DirectConversation::query()->whereKey($conversation->id)->lockForUpdate()->first();
            $conversation->participants()->detach($member->id);
            DB::table('read_markers')->where('member_id', $member->id)->where('direct_conversation_id', $conversation->id)->delete();

            if ($conversation->participants()->exists()) {
                return false;
            }

            $conversation->delete();

            return true;
        });

        // The leaver's other tabs stop receiving it at once.
        $access->notifyLost($member->id, [$conversation->reference()]);

        if (! $erased) {
            LiveUpdates::send(new ParticipantsChanged($conversation));
        }

        return to_route('dashboard');
    }

    /**
     * The Members named in member_ids, without the acting one.
     *
     * @return Collection<int, Member>
     */
    private function members(Request $request, Member $actor, int $max): Collection
    {
        $request->validate([
            'member_ids' => ['required', 'array', 'min:1', 'max:'.$max],
            'member_ids.*' => ['integer', 'distinct', Rule::exists('members', 'id'), Rule::notIn([$actor->id])],
        ], [
            'member_ids.max' => __('chat.direct_too_many', ['max' => DirectConversation::MAX_PARTICIPANTS]),
        ], ['member_ids' => __('chat.direct_members')]);

        return Member::query()->whereKey($request->input('member_ids'))->get()->toBase();
    }

    /**
     * Refuse when any of the Members has Blocked the one acting.
     *
     * @param  Collection<int, Member>  $members
     *
     * @throws ValidationException
     */
    private function refuseBlocked(Member $actor, Collection $members): void
    {
        $blocker = $actor->blockedBy()->whereKey($members->pluck('id'))->first();

        if ($blocker !== null) {
            throw ValidationException::withMessages([
                'member_ids' => __('blocking.refused', ['member' => $blocker->display_name]),
            ]);
        }
    }

    /**
     * Refuse Banned and unverified Members, whom Member search doesn't offer either.
     *
     * @param  Collection<int, Member>  $members
     *
     * @throws ValidationException
     */
    private function refuseUnavailable(Collection $members): void
    {
        $unavailable = $members->first(fn (Member $m): bool => $m->isBanned() || $m->email_verified_at === null);

        if ($unavailable !== null) {
            throw ValidationException::withMessages([
                'member_ids' => __('chat.direct_member_unavailable', ['member' => $unavailable->display_name]),
            ]);
        }
    }

    /**
     * The conversation of exactly these two Members, if there is one.
     */
    private function pairWith(Member $one, Member $other): ?DirectConversation
    {
        return DirectConversation::query()
            ->whereHas('participants', fn ($query) => $query->whereKey($one->id))
            ->whereHas('participants', fn ($query) => $query->whereKey($other->id))
            ->has('participants', '=', 2)
            ->first();
    }
}
