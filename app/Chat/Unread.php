<?php

namespace App\Chat;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Events\ReadMarkerMoved;
use App\Models\Channel;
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
        if ($channelIds === []) {
            return [];
        }

        $roleIds = $this->roleIds($member);

        $rows = $this->unreadMessages($member, $channelIds)
            ->selectRaw('messages.channel_id, count(*) as unread')
            ->selectRaw(
                'sum(case when exists ('.
                    'select 1 from mentions where mentions.message_id = messages.id and (mentions.member_id = ? or mentions.role_id in ('.implode(',', array_fill(0, count($roleIds), '?')).'))'.
                ') then 1 else 0 end) as mentions',
                [$member->id, ...$roleIds],
            )
            ->groupBy('messages.channel_id')
            ->get();

        return $rows->mapWithKeys(fn (object $row): array => [
            (int) $row->channel_id => ['unread' => (int) $row->unread, 'mentions' => (int) $row->mentions],
        ])->all();
    }

    /**
     * The Member's marker in the Channel: the id of the last Message they have read, or 0.
     */
    public function lastRead(Member $member, Channel $channel): int
    {
        return (int) ReadMarker::query()
            ->where('member_id', $member->id)
            ->where('channel_id', $channel->id)
            ->value('last_read_message_id');
    }

    /**
     * Move the marker forward to the Message (never back) and tell the Member's
     * other tabs.
     */
    public function markRead(Member $member, Channel $channel, int $messageId): void
    {
        $moved = DB::transaction(function () use ($member, $channel, $messageId): bool {
            $marker = ReadMarker::query()
                ->where('member_id', $member->id)
                ->where('channel_id', $channel->id)
                ->lockForUpdate()
                ->first();

            if ($marker !== null && $marker->last_read_message_id >= $messageId) {
                return false;
            }

            $marker ??= tap(new ReadMarker, function (ReadMarker $marker) use ($member, $channel): void {
                $marker->member_id = $member->id;
                $marker->channel_id = $channel->id;
            });
            $marker->last_read_message_id = $messageId;
            $marker->save();

            return true;
        });

        if ($moved) {
            rescue(function () use ($member, $channel, $messageId): void {
                broadcast(new ReadMarkerMoved($member->id, $channel->id, $messageId));
            });
        }
    }

    /**
     * The Members who may view the Channel, without the given one: who to tell
     * about a new Message there.
     *
     * @return Collection<int, Member>
     */
    public function viewers(Channel $channel, ?Member $except = null): Collection
    {
        $channel->loadMissing('overrides');

        return Member::query()
            ->with('roles')
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
            ->get()
            ->filter(fn (Member $member): bool => $this->authorisation->can($member, Permission::ViewChannel, $channel))
            ->values()
            ->toBase();
    }

    /**
     * @param  array<int, int>  $channelIds
     */
    private function unreadMessages(Member $member, array $channelIds): Builder
    {
        return DB::table('messages')
            ->leftJoin('read_markers', function (JoinClause $join) use ($member): void {
                $join->on('read_markers.channel_id', '=', 'messages.channel_id')
                    ->where('read_markers.member_id', '=', $member->id);
            })
            ->whereIn('messages.channel_id', $channelIds)
            ->where(fn (Builder $query) => $query->whereNull('messages.member_id')->orWhere('messages.member_id', '!=', $member->id))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereNotNull('read_markers.id')->whereColumn('messages.id', '>', 'read_markers.last_read_message_id'))
                ->orWhere(fn (Builder $query) => $query->whereNull('read_markers.id')->where('messages.created_at', '>=', $member->created_at)));
    }

    /**
     * @return array<int, int> the Member's Role ids, Everyone's included
     */
    private function roleIds(Member $member): array
    {
        return [...$member->roles->pluck('id')->map(fn ($id): int => (int) $id)->all(), Role::everyone()->id];
    }
}
