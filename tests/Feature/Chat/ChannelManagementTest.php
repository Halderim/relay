<?php

use App\Access\Permission;
use App\Models\Category;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use Illuminate\Broadcasting\BroadcastManager;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Category names in sidebar order.
 *
 * @return list<string>
 */
function categoryOrder(): array
{
    return Category::query()->ordered()->pluck('name')->all();
}

/**
 * Channel names of a Category in sidebar order.
 *
 * @return list<string>
 */
function channelOrder(Category $category): array
{
    return $category->channels()->pluck('name')->all();
}

function managerRole(Permission ...$extra): Role
{
    return Role::factory()->granting(Permission::ManageChannels, Permission::ViewChannel, Permission::PostMessages, ...$extra)->create();
}

beforeEach(function () {
    $this->category = Category::factory()->create(['name' => 'Text', 'position' => 0]);
    $this->channel = Channel::factory()->for($this->category)->create(['name' => 'general', 'position' => 0]);
});

describe('management requires the manage Channels Permission', function () {
    test('a Member without it is refused everywhere', function () {
        $this->actingAs(Member::factory()->create());
        $role = Role::factory()->create();

        $this->post(route('categories.store'), ['name' => 'New'])->assertForbidden();
        $this->patch(route('categories.update', $this->category), ['name' => 'Renamed'])->assertForbidden();
        $this->post(route('categories.move', $this->category), ['direction' => 'down'])->assertForbidden();
        $this->delete(route('categories.destroy', $this->category))->assertForbidden();
        $this->get(route('channels.settings', $this->channel))->assertForbidden();
        $this->patch(route('channels.update', $this->channel), ['name' => 'x', 'category_id' => $this->category->id])->assertForbidden();
        $this->post(route('channels.move', $this->channel), ['direction' => 'down'])->assertForbidden();
        $this->delete(route('channels.destroy', $this->channel))->assertForbidden();
        $this->put(route('channels.overrides.update', [$this->channel, $role]), ['deny' => ['view_channel']])->assertForbidden();

        expect($this->category->fresh()->name)->toBe('Text')
            ->and(Channel::query()->count())->toBe(1);
    });

    test('a Member whose Role grants it can manage, and is offered management in the sidebar', function () {
        $this->actingAs(memberWith(managerRole()));

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sidebar.canManageChannels', true)
                ->where('canManage', true));

        $this->post(route('categories.store'), ['name' => 'Voice'])->assertSessionHasNoErrors();
        $this->get(route('channels.settings', $this->channel))->assertOk();
    });
});

describe('Categories', function () {
    beforeEach(function () {
        $this->actingAs(memberWith(managerRole()));
    });

    test('can be renamed', function () {
        $this->patch(route('categories.update', $this->category), ['name' => 'Chat'])->assertSessionHasNoErrors();

        expect($this->category->fresh()->name)->toBe('Chat');
    });

    test('can be moved up and down', function () {
        Category::factory()->create(['name' => 'Games', 'position' => 1]);
        Category::factory()->create(['name' => 'Music', 'position' => 2]);

        $this->post(route('categories.move', $this->category), ['direction' => 'down']);
        expect(categoryOrder())->toBe(['Games', 'Text', 'Music']);

        $this->post(route('categories.move', $this->category), ['direction' => 'down']);
        expect(categoryOrder())->toBe(['Games', 'Music', 'Text']);

        // Already at the bottom: nothing happens.
        $this->post(route('categories.move', $this->category), ['direction' => 'down']);
        expect(categoryOrder())->toBe(['Games', 'Music', 'Text']);

        $this->post(route('categories.move', $this->category), ['direction' => 'up']);
        expect(categoryOrder())->toBe(['Games', 'Text', 'Music']);
    });

    test('only move up or down', function () {
        $this->post(route('categories.move', $this->category), ['direction' => 'sideways'])->assertSessionHasErrors('direction');
    });

    test('can be deleted when empty', function () {
        $empty = Category::factory()->create();

        $this->delete(route('categories.destroy', $empty))->assertSessionHasNoErrors();

        expect(Category::query()->find($empty->id))->toBeNull();
    });

    test('cannot be deleted while they hold Channels', function () {
        $this->delete(route('categories.destroy', $this->category))
            ->assertSessionHasErrors(['category' => 'Move or delete the Channels of this Category first.']);

        expect(Category::query()->find($this->category->id))->not->toBeNull();
    });
});

describe('Channels', function () {
    beforeEach(function () {
        $this->actingAs(memberWith(managerRole()));
    });

    test('show their settings with the Roles and the Channel-scoped Permissions', function () {
        $role = Role::factory()->create(['name' => 'Helpers', 'rank' => 1]);
        ChannelOverride::factory()->for($this->channel)->for($role)->create(['allow' => ['post_messages']]);

        $this->get(route('channels.settings', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->component('channels/Settings')
                ->where('channel.name', 'general')
                ->where('categories.0.name', 'Text')
                ->has('permissions', count(Permission::channelScoped()))
                ->where('roles', fn ($roles) => collect($roles)->firstWhere('name', 'Helpers')['allow'] === ['post_messages']
                    && collect($roles)->last()['isEveryone'] === true));
    });

    test('can be renamed and described', function () {
        $this->patch(route('channels.update', $this->channel), [
            'name' => 'lobby',
            'description' => 'Say hello',
            'category_id' => $this->category->id,
        ])->assertSessionHasNoErrors();

        expect($this->channel->fresh())->name->toBe('lobby')->description->toBe('Say hello');
    });

    test('can be moved to another Category, where they go last', function () {
        $games = Category::factory()->create(['name' => 'Games']);
        Channel::factory()->for($games)->create(['name' => 'chess', 'position' => 0]);

        $this->patch(route('channels.update', $this->channel), ['name' => 'general', 'category_id' => $games->id])
            ->assertSessionHasNoErrors();

        expect(channelOrder($games))->toBe(['chess', 'general'])
            ->and(channelOrder($this->category))->toBe([]);
    });

    test('can be reordered within their Category', function () {
        Channel::factory()->for($this->category)->create(['name' => 'random', 'position' => 1]);

        $this->post(route('channels.move', $this->channel), ['direction' => 'down']);

        expect(channelOrder($this->category))->toBe(['random', 'general']);
    });

    test('can be deleted with their Messages', function () {
        $message = Message::factory()->for($this->channel)->create();

        $this->delete(route('channels.destroy', $this->channel))->assertRedirect(route('dashboard'));

        expect(Channel::query()->find($this->channel->id))->toBeNull()
            ->and(Message::query()->find($message->id))->toBeNull();
    });

    test('a Channel the manager cannot view cannot be managed either', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => ['view_channel']]);

        $this->get(route('channels.settings', $this->channel))->assertNotFound();
        $this->delete(route('channels.destroy', $this->channel))->assertNotFound();
    });
});

describe('Channel Overrides', function () {
    beforeEach(function () {
        $this->manager = managerRole();
        $this->manager->forceFill(['rank' => 5])->save();
        $this->actingAs(memberWith($this->manager));
    });

    test('can be set for a Role as allow or deny, and an empty one is removed', function () {
        $role = Role::factory()->create(['rank' => 1]);

        $this->put(route('channels.overrides.update', [$this->channel, $role]), [
            'allow' => ['post_messages'],
            'deny' => ['view_channel'],
        ])->assertSessionHasNoErrors();

        $override = $this->channel->overrides()->sole();
        expect($override->allow)->toBe(['post_messages'])->and($override->deny)->toBe(['view_channel']);

        $this->put(route('channels.overrides.update', [$this->channel, $role]), ['allow' => [], 'deny' => []])
            ->assertSessionHasNoErrors();

        expect($this->channel->overrides()->count())->toBe(0);
    });

    test('only accept Channel-scoped Permissions, each either allowed or denied', function (array $input) {
        $this->put(route('channels.overrides.update', [$this->channel, Role::everyone()]), $input)
            ->assertSessionHasErrors();

        expect($this->channel->overrides()->count())->toBe(0);
    })->with([
        'not Channel-scoped' => [['allow' => ['manage_roles']]],
        'unknown' => [['deny' => ['fly']]],
        'both allowed and denied' => [['allow' => ['view_channel'], 'deny' => ['view_channel']]],
    ]);

    test('cannot be set for a Role at or above the manager\'s own highest Role', function () {
        $above = Role::factory()->create(['rank' => 9]);

        foreach ([$above, $this->manager] as $role) {
            $this->put(route('channels.overrides.update', [$this->channel, $role]), ['deny' => ['post_messages']])
                ->assertSessionHasErrors('role');
        }

        expect($this->channel->overrides()->count())->toBe(0);
    });

    test('cannot change a Permission the manager does not hold in the Channel', function () {
        $this->put(route('channels.overrides.update', [$this->channel, Role::everyone()]), ['allow' => ['delete_others_messages']])
            ->assertSessionHasErrors('permissions');

        expect($this->channel->overrides()->count())->toBe(0);
    });

    test('keep Permissions the manager does not hold when they change others', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => ['delete_others_messages']]);

        $this->put(route('channels.overrides.update', [$this->channel, Role::everyone()]), [
            'deny' => ['delete_others_messages', 'post_messages'],
        ])->assertSessionHasNoErrors();

        expect($this->channel->overrides()->sole()->deny)->toBe(['delete_others_messages', 'post_messages']);
    });
});

test('denying view to Everyone and allowing it for a Role makes a private Channel', function () {
    $members = Role::factory()->create(['name' => 'Members', 'rank' => 1]);
    $insider = memberWith($members);
    $outsider = Member::factory()->create();

    $this->actingAs(owner());
    $this->put(route('channels.overrides.update', [$this->channel, Role::everyone()]), ['deny' => ['view_channel']])->assertSessionHasNoErrors();
    $this->put(route('channels.overrides.update', [$this->channel, $members]), ['allow' => ['view_channel']])->assertSessionHasNoErrors();

    $this->actingAs($insider)
        ->get(route('channels.show', $this->channel))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('sidebar.categories.0.channels.0.name', 'general'));

    $this->actingAs($outsider);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('sidebar.categories', []));
    $this->get(route('channels.show', $this->channel))->assertNotFound();
    $this->post(route('channels.messages.store', $this->channel), ['body' => 'hi'])->assertNotFound();

    // Nor can the outsider subscribe to its broadcast channel; the insider can.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
    ]);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');

    $subscribe = ['socket_id' => '1234.5678', 'channel_name' => "private-channels.{$this->channel->id}"];
    $this->actingAs($outsider)->post('/broadcasting/auth', $subscribe)->assertForbidden();
    $this->actingAs($insider)->post('/broadcasting/auth', $subscribe)->assertOk();
});

test('a read-only Channel: denying post to Everyone leaves reading', function () {
    $this->actingAs(owner())
        ->put(route('channels.overrides.update', [$this->channel, Role::everyone()]), ['deny' => ['post_messages']]);

    $this->actingAs(Member::factory()->create());
    $this->get(route('channels.show', $this->channel))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canPost', false));
    $this->post(route('channels.messages.store', $this->channel), ['body' => 'hi'])->assertForbidden();
});
