<?php

namespace App\Access;

use App\Chat\LiveUpdates;
use App\Events\AccessChanged;
use App\Models\Channel;
use App\Models\Member;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Tells Members at once when a change takes view of a Channel from them or gives
 * it (spec: live Messages reach only those who can currently see them). It
 * compares which Channels each Member can see before and after the change.
 */
class AccessChanges
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Run a change that may alter who sees which Channels, then tell each Member
     * whose view changed.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @param  Channel|null  $channel  only this Channel can be affected
     * @param  list<int>|null  $memberIds  only these Members can be affected
     * @return T
     */
    public function runAndNotify(Closure $change, ?Channel $channel = null, ?array $memberIds = null): mixed
    {
        $before = $this->visible($channel, $memberIds);
        $result = $change();
        $after = $this->visible($channel, $memberIds);

        foreach (array_keys($before + $after) as $memberId) {
            $had = $before[$memberId] ?? [];
            $has = $after[$memberId] ?? [];
            $lost = array_values(array_diff($had, $has));

            if ($lost !== [] || array_diff($has, $had) !== []) {
                $this->notifyLost($memberId, array_map(fn (int $id): array => ['type' => 'channel', 'id' => $id], $lost));
            }
        }

        return $result;
    }

    /**
     * Tell one Member what they lost, once the change is committed.
     *
     * @param  list<array{type: string, id: int}>  $lost
     */
    public function notifyLost(int $memberId, array $lost): void
    {
        DB::afterCommit(fn () => LiveUpdates::send(new AccessChanged($memberId, $lost)));
    }

    /**
     * The Channels each Member can see, from fresh models so nothing cached
     * from before the change counts.
     *
     * @param  list<int>|null  $memberIds
     * @return array<int, list<int>>
     */
    private function visible(?Channel $channel, ?array $memberIds): array
    {
        $channels = Channel::query()->with('overrides')
            ->when($channel !== null, fn ($query) => $query->whereKey($channel?->id))
            ->get();
        $members = Member::query()->with('roles')
            ->when($memberIds !== null, fn ($query) => $query->whereKey($memberIds))
            ->get();

        $visible = [];

        foreach ($members as $member) {
            $visible[$member->id] = array_values($channels
                ->filter(fn (Channel $one): bool => $this->authorisation->can($member, Permission::ViewChannel, $one))
                ->map(fn (Channel $one): int => $one->id)
                ->all());
        }

        return $visible;
    }
}
