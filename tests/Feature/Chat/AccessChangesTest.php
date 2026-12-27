<?php

use App\Access\Permission;
use App\Events\AccessChanged;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Channel;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/**
 * Who is told, and about which conversations: the Members an access change
 * reached, with what they can no longer see.
 *
 * @return array<int, list<string>>
 */
function accessChanges(): array
{
    $told = [];

    Event::assertDispatched(AccessChanged::class, function (AccessChanged $event) use (&$told): bool {
        expect($event->broadcastOn()->name)->toBe('private-members.'.$event->memberId)
            ->and($event->broadcastAs())->toBe('access.changed');
        $told[$event->memberId] = array_map(fn (array $ref): string => $ref['type'].':'.$ref['id'], $event->broadcastWith()['lost']);

        return true;
    });

    ksort($told);

    return $told;
}

beforeEach(function () {
    app(Settings::class)->set(Setting::RequireAdminTwoFactor, false);
    $this->channel = Channel::factory()->create(['name' => 'general']);
    $this->other = Channel::factory()->create(['name' => 'random']);
});

describe('a Channel Override', function () {
    beforeEach(function () {
        $this->manager = Role::factory()->granting(Permission::ManageChannels, Permission::ViewChannel)->create(['rank' => 5]);
        $this->guests = Role::factory()->create(['rank' => 1]);
        $this->guest = memberWith($this->guests);
        $this->bystander = Member::factory()->create();
        $this->actingAs(memberWith($this->manager));
        Event::fake([AccessChanged::class]);
    });

    test('that denies view tells only the Members who lose it, about that Channel', function () {
        $this->put(route('channels.overrides.update', [$this->channel, $this->guests]), ['deny' => ['view_channel']])
            ->assertSessionHasNoErrors();

        expect(accessChanges())->toBe([$this->guest->id => ['channel:'.$this->channel->id]]);
    });

    test('that gives view back tells them too, with nothing lost, so the sidebar shows it again', function () {
        $this->put(route('channels.overrides.update', [$this->channel, $this->guests]), ['deny' => ['view_channel']]);
        Event::fake([AccessChanged::class]);

        $this->put(route('channels.overrides.update', [$this->channel, $this->guests]), ['allow' => [], 'deny' => []]);

        expect(accessChanges())->toBe([$this->guest->id => []]);
    });

    test('that leaves view alone tells nobody', function () {
        $this->put(route('channels.overrides.update', [$this->channel, $this->guests]), ['deny' => ['post_messages']])
            ->assertSessionHasNoErrors();

        Event::assertNotDispatched(AccessChanged::class);
    });
});

describe('Roles', function () {
    beforeEach(function () {
        // Only the Readers Role gives view, so changing it changes who sees the Channels.
        $everyone = Role::everyone();
        $everyone->permissions = array_values(array_diff($everyone->permissions, [Permission::ViewChannel->value]));
        $everyone->save();
        $this->readers = Role::factory()->granting(Permission::ViewChannel)->create(['name' => 'Readers']);
        $this->reader = memberWith($this->readers);
        $this->bystander = Member::factory()->create();
        $this->actingAs(owner());
        Event::fake([AccessChanged::class]);
    });

    test('taking view from a Role tells its Members about every Channel; the Owner sees all regardless', function () {
        Livewire::test(EditRole::class, ['record' => $this->readers->getRouteKey()])
            ->fillForm(['permissions' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(accessChanges())->toBe([$this->reader->id => ['channel:'.$this->channel->id, 'channel:'.$this->other->id]]);
    });

    test('deleting a Role tells its Members', function () {
        Livewire::test(EditRole::class, ['record' => $this->readers->getRouteKey()])->callAction('delete');

        expect(accessChanges())->toBe([$this->reader->id => ['channel:'.$this->channel->id, 'channel:'.$this->other->id]]);
    });

    test('taking a Role from a Member tells only that Member', function () {
        memberWith($this->readers);

        Livewire::test(EditMember::class, ['record' => $this->reader->getRouteKey()])
            ->fillForm(['roles' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(accessChanges())->toBe([$this->reader->id => ['channel:'.$this->channel->id, 'channel:'.$this->other->id]]);
    });

    test('giving Everyone view tells everyone who gains it', function () {
        Livewire::test(ListRoles::class)
            ->callAction('everyone', ['permissions' => [Permission::ViewChannel->value]]);

        expect(accessChanges())->toBe([$this->bystander->id => []]);
    });
});

describe('a Direct Conversation', function () {
    test('leaving it tells the leaver\'s other tabs, and nobody else', function () {
        $ada = Member::factory()->create();
        $bob = Member::factory()->create();
        $conversation = DirectConversation::factory()->between($ada, $bob)->create();
        Event::fake([AccessChanged::class]);

        $this->actingAs($ada)->delete(route('direct.leave', $conversation))->assertRedirect(route('dashboard'));

        expect(accessChanges())->toBe([$ada->id => ['direct:'.$conversation->id]]);
    });
});
