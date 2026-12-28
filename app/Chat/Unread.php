<?php

namespace App\Chat;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Events\ReadMarkerMoved;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\ReadMarker;
use App\Models\Role;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Unread state, derived from one read marker per Member and Channel. A Message
 * is unread when it is newer than the marker and someone else wrote it. Without
 * a marker, only Messages from after the Member joined count, so a newcomer
 * doesn't start with the whole history unread.
 */
class Unread
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Unread Messages and unread Mentions of the Member, for each of the Channels.
     *
     * @param  array<int, int>  $channelIds
     * @return array<int, array{unread: int, mentions: int}> keyed by Channel id, only Channels with something unread
     */
    public function counts(Member $member, array $channelIds): array
    {
        return $this->countIn($member, 'channel_id', $channelIds);
    }

    /**
     * The same for the Member's Direct Conversations.
     *
     * @param  array<int, int>  $conversationIds
     * @return array<int, array{unread: int, mentions: int}> keyed by Direct Conversation id
     */
    public function directCounts(Member $member, array $conversationIds): array
    {
        return $this->countIn($member, 'direct_conversation_id', $conversationIds);
    }

    /**
     * @param  'channel_id'|'direct_conversation_id'  $column
     * @param  array<int, int>  $ids
     * @return array<int, array{unread: int, mentions: int}>
     */
    private function countIn(Member $member, string $column, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $roleIds = $this->roleIds($member);

        $rows = $this->unreadMessages($member, $column, $ids)
            ->selectRaw("messages.{$column} as conversation_id, count(*) as unread")
            ->selectRaw(
                'sum(case when exists ('.
                    'select 1 from mentions where mentions.message_id = messages.id and (mentions.member_id = ? or mentions.role_id in ('.implode(',', array_fill(0, count($roleIds), '?')).'))'.
                ') then 1 else 0 end) as mentions',
                [$member->id, ...$roleIds],
            )
            ->groupBy("messages.{$column}")
            ->get();

        return $rows->mapWithKeys(fn (object $row): array => [
            (int) $row->conversation_id => ['unread' => (int) $row->unread, 'mentions' => (int) $row->mentions],
        ])->all();
    }

    /**
     * The Member's marker in the Conversation: the id of the last Message they have read, or 0.
     */
    public function lastRead(Member $member, Conversation $conversation): int
    {
        return (int) ReadMarker::query()
            ->where('member_id', $member->id)
            ->where($conversation->foreignKeyColumn(), $conversation->reference()['id'])
            ->value('last_read_message_id');
    }

    /**
     * Move the marker forward to the Message (never back) and tell the Member's
     * other tabs.
     */
    public function markRead(Member $member, Conversation $conversation, int $messageId): void
    {
        $column = $conversation->foreignKeyColumn();
        $id = $conversation->reference()['id'];

        $moved = DB::transaction(function () use ($member, $column, $id, $messageId): bool {
            $marker = ReadMarker::query()
                ->where('member_id', $member->id)
                ->where($column, $id)
                ->lockForUpdate()
                ->first();

            if ($marker !== null && $marker->last_read_message_id >= $messageId) {
                return false;
            }

            $marker ??= tap(new ReadMarker, function (ReadMarker $marker) use ($member, $column, $id): void {
                $marker->member_id = $member->id;
                $marker->{$column} = $id;
            });
            $marker->last_read_message_id = $messageId;
            $marker->save();

            return true;
        });

        if ($moved) {
            rescue(function () use ($member, $conversation, $messageId): void {
                broadcast(new ReadMarkerMoved($member->id, $conversation, $messageId));
            });
        }
    }

    /**
     * The Members who may read the Conversation, without the given one: who to
     * tell about a new Message there. For a Direct Conversation, its participants.
     *
     * @return Collection<int, Member>
     */
    public function viewers(Conversation $conversation, ?Member $except = null): Collection
    {
        if ($conversation instanceof DirectConversation) {
            // A Banned Member reads nothing, so they aren't told about anything either.
            return $conversation->participants()
                ->whereNull('members.banned_at')
                ->with('roles')
                ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
                ->get()
                ->toBase();
        }

        /** @var Channel $conversation */
        $conversation->loadMissing('overrides');

        return Member::query()
            ->with('roles')
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
            ->get()
            ->filter(fn (Member $member): bool => $this->authorisation->can($member, Permission::ViewChannel, $conversation))
            ->values()
            ->toBase();
    }

    /**
     * Others' Messages after the Member's marker; without a marker, those since
     * the Member joined the Instance (Channels) or the conversation (Direct Conversations).
     *
     * @param  'channel_id'|'direct_conversation_id'  $column
     * @param  array<int, int>  $ids
     */
    private function unreadMessages(Member $member, string $column, array $ids): Builder
    {
        $query = DB::table('messages')
            ->leftJoin('read_markers', function (JoinClause $join) use ($member, $column): void {
                $join->on("read_markers.{$column}", '=', "messages.{$column}")
                    ->where('read_markers.member_id', '=', $member->id);
            })
            ->whereIn("messages.{$column}", $ids)
            ->where(fn (Builder $query) => $query->whereNull('messages.member_id')->orWhere('messages.member_id', '!=', $member->id));

        if ($column === 'direct_conversation_id') {
            $query->join('direct_conversation_member as joined', function (JoinClause $join) use ($member): void {
                $join->on('joined.direct_conversation_id', '=', 'messages.direct_conversation_id')
                    ->where('joined.member_id', '=', $member->id);
            });
        }

        return $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNotNull('read_markers.id')->whereColumn('messages.id', '>', 'read_markers.last_read_message_id'))
            ->orWhere(fn (Builder $query) => $column === 'direct_conversation_id'
                ? $query->whereNull('read_markers.id')->whereColumn('messages.created_at', '>=', 'joined.joined_at')
                : $query->whereNull('read_markers.id')->where('messages.created_at', '>=', $member->created_at)));
    }

    /**
     * @return array<int, int> the Member's Role ids, Everyone's included
     */
    private function roleIds(Member $member): array
    {
        return [...$member->roles->pluck('id')->map(fn ($id): int => (int) $id)->all(), Role::everyone()->id];
    }
}
