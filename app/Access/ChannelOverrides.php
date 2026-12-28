<?php

namespace App\Access;

use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Validation\ValidationException;

/**
 * Sets the Channel Override of one Role in one Channel, with the same limits as
 * Role management: only for Everyone or a Role below the Member's own highest
 * Role, and only changing Permissions the Member holds in that Channel.
 */
class ChannelOverrides
{
    public function __construct(
        private readonly Authorisation $authorisation,
        private readonly AccessChanges $access,
    ) {}

    public function mayEdit(Member $member, Role $role): bool
    {
        return $role->isEveryone() || $this->authorisation->ranksAbove($member, $role);
    }

    /**
     * The Permissions the Member may allow, deny or reset in this Channel.
     *
     * @return list<Permission>
     */
    public function editablePermissions(Member $member, Channel $channel): array
    {
        return array_values(array_filter(
            Permission::channelScoped(),
            fn (Permission $permission): bool => $this->authorisation->can($member, $permission, $channel),
        ));
    }

    /**
     * Replaces the override; an empty allow and deny removes it.
     *
     * @param  list<string>  $allow
     * @param  list<string>  $deny
     *
     * @throws ValidationException
     */
    public function set(Member $member, Channel $channel, Role $role, array $allow, array $deny): void
    {
        if (! $this->mayEdit($member, $role)) {
            throw ValidationException::withMessages(['role' => __('chat.overrides.role_too_high')]);
        }

        /** @var ChannelOverride|null $current */
        $current = $channel->overrides()->where('role_id', $role->id)->first();
        $editable = array_map(fn (Permission $permission) => $permission->value, $this->editablePermissions($member, $channel));

        foreach (Permission::channelScoped() as $permission) {
            $before = $this->state($current->allow ?? [], $current->deny ?? [], $permission->value);
            $after = $this->state($allow, $deny, $permission->value);

            if ($before !== $after && ! in_array($permission->value, $editable, true)) {
                throw ValidationException::withMessages([
                    'permissions' => __('chat.overrides.permission_not_held', ['permission' => $permission->label()]),
                ]);
            }
        }

        // Members who lose view of the Channel leave it at once.
        $this->access->runAndNotify(function () use ($channel, $role, $current, $allow, $deny): void {
            if ($allow === [] && $deny === []) {
                $current?->delete();
            } else {
                $channel->overrides()->updateOrCreate(['role_id' => $role->id], ['allow' => $allow, 'deny' => $deny]);
            }

            $channel->unsetRelation('overrides');
        }, channel: $channel);
    }

    /**
     * @param  list<string>  $allow
     * @param  list<string>  $deny
     */
    private function state(array $allow, array $deny, string $permission): string
    {
        return match (true) {
            in_array($permission, $allow, true) => 'allow',
            in_array($permission, $deny, true) => 'deny',
            default => 'inherit',
        };
    }
}
