<?php

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Role;

/*
 * The resolution order as a table, since the matrix is awkward to express through HTTP:
 * the union of the Member's Roles (Everyone included), then Everyone's Channel Override,
 * then the Channel Overrides of the Member's other Roles, where an allow wins over a deny.
 *
 * Each case: whether Everyone grants View Channels, whether the Member's Role A grants it,
 * the overrides as [role => 'allow'|'deny'] (roles: everyone, a, b, unheld), and the outcome.
 */
dataset('resolution', [
    'no overrides: Everyone grants' => [true, false, [], true],
    'no overrides: a Role grants' => [false, true, [], true],
    'no overrides: nothing grants' => [false, false, [], false],
    'Everyone denies, though a Role grants it Instance-wide' => [true, true, ['everyone' => 'deny'], false],
    'Everyone allows what no Role grants' => [false, false, ['everyone' => 'allow'], true],
    'private Channel: Everyone denies, the Role allows' => [true, false, ['everyone' => 'deny', 'a' => 'allow'], true],
    'the Member\'s Role denies what Everyone allows' => [true, true, ['everyone' => 'allow', 'a' => 'deny'], false],
    'the Member\'s Role denies what the Roles grant' => [true, true, ['a' => 'deny'], false],
    'allow wins over deny among the other Roles' => [true, false, ['a' => 'deny', 'b' => 'allow'], true],
    'allow wins over deny, Everyone denying too' => [false, false, ['everyone' => 'deny', 'a' => 'allow', 'b' => 'deny'], true],
    'an override for a Role the Member lacks has no effect' => [true, false, ['unheld' => 'deny'], true],
    'an allow for a Role the Member lacks has no effect' => [false, false, ['unheld' => 'allow'], false],
]);

test('Channel Overrides resolve in order', function (bool $everyoneGrants, bool $roleGrants, array $overrides, bool $expected) {
    $view = Permission::ViewChannel->value;
    Role::everyone()->update(['permissions' => $everyoneGrants ? [$view] : []]);

    $roles = [
        'everyone' => Role::everyone(),
        'a' => Role::factory()->create(['permissions' => $roleGrants ? [$view] : []]),
        'b' => Role::factory()->create(),
        'unheld' => Role::factory()->create(),
    ];
    $member = memberWith($roles['a'], $roles['b']);
    $channel = Channel::factory()->create();

    foreach ($overrides as $role => $kind) {
        ChannelOverride::factory()->for($channel)->for($roles[$role])->create([
            'allow' => $kind === 'allow' ? [$view] : [],
            'deny' => $kind === 'deny' ? [$view] : [],
        ]);
    }

    $authorisation = app(Authorisation::class);

    expect($authorisation->can($member, Permission::ViewChannel, $channel->fresh()))->toBe($expected);
})->with('resolution');

test('outside a Channel, Channel Overrides do not apply', function () {
    Role::everyone()->update(['permissions' => [Permission::ViewChannel->value]]);
    $channel = Channel::factory()->create();
    ChannelOverride::factory()->for($channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
    $member = Member::factory()->create();

    expect(app(Authorisation::class)->can($member, Permission::ViewChannel))->toBeTrue()
        ->and(app(Authorisation::class)->can($member, Permission::ViewChannel, $channel->fresh()))->toBeFalse();
});

test('Channel Overrides only apply to Channel-scoped Permissions', function () {
    $channel = Channel::factory()->create();
    ChannelOverride::factory()->for($channel)->for(Role::everyone())->create(['allow' => [Permission::ManageRoles->value]]);

    expect(app(Authorisation::class)->can(Member::factory()->create(), Permission::ManageRoles, $channel->fresh()))->toBeFalse();
});

test('the Owner is always allowed, whatever the Channel Overrides say', function () {
    $channel = Channel::factory()->create();
    ChannelOverride::factory()->for($channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value, Permission::PostMessages->value]]);

    expect(app(Authorisation::class)->can(owner(), Permission::ViewChannel, $channel->fresh()))->toBeTrue()
        ->and(app(Authorisation::class)->can(owner(), Permission::PostMessages, $channel->fresh()))->toBeTrue();
});
