<?php

use App\Access\Permission;
use App\Events\MessagePosted;
use App\Models\Category;
use App\Models\Channel;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Sets what Everyone grants, so tests start from a known baseline.
 */
function everyoneGrants(Permission ...$permissions): void
{
    Role::everyone()->update(['permissions' => array_map(fn (Permission $permission) => $permission->value, $permissions)]);
}

/**
 * Asks to subscribe to a Channel's broadcast channel the way Echo does.
 */
function subscribeTo(Channel $channel): TestResponse
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '123456',
    ]);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');

    return test()->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => "private-channels.{$channel->id}",
    ]);
}

beforeEach(function () {
    $this->channel = Channel::factory()->create(['name' => 'lobby']);
});

describe('a Member without the view Permission', function () {
    beforeEach(function () {
        everyoneGrants(Permission::PostMessages);
        $this->actingAs(Member::factory()->create());
    });

    test('does not see the Channel or its Category in the sidebar', function () {
        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('sidebar.categories', []));
    });

    test('cannot load its history, as if it did not exist', function () {
        $this->get(route('channels.show', $this->channel))->assertNotFound();
    });

    test('cannot post in it, even with the post Permission', function () {
        Event::fake([MessagePosted::class]);

        $this->post(route('channels.messages.store', $this->channel), ['body' => 'hi'])->assertNotFound();

        expect($this->channel->messages()->count())->toBe(0);
        Event::assertNotDispatched(MessagePosted::class);
    });

    test('cannot subscribe to its broadcast channel', function () {
        subscribeTo($this->channel)->assertForbidden();
    });

    test('lands on the empty chat home instead of the Channel', function () {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    });
});

describe('a Member whose Role grants the view Permission', function () {
    beforeEach(function () {
        everyoneGrants();
        $this->actingAs(memberWith(Role::factory()->granting(Permission::ViewChannel)->create()));
    });

    test('sees the Channel in the sidebar and lands on it', function () {
        $this->get(route('dashboard'))->assertRedirect(route('channels.show', $this->channel));

        $this->get(route('channels.show', $this->channel))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sidebar.categories.0.channels.0.name', 'lobby')
                ->where('canPost', false));
    });

    test('can subscribe to its broadcast channel', function () {
        subscribeTo($this->channel)->assertOk()->assertJsonStructure(['auth']);
    });

    test('is refused when posting without the post Permission', function () {
        $this->post(route('channels.messages.store', $this->channel), ['body' => 'hi'])->assertForbidden();

        expect($this->channel->messages()->count())->toBe(0);
    });
});

test('effective Permissions are the union of all the Member\'s Roles, Everyone included', function () {
    everyoneGrants(Permission::ViewChannel);
    $poster = Role::factory()->granting(Permission::PostMessages)->create();
    $other = Role::factory()->granting(Permission::AddReactions)->create();

    $this->actingAs(memberWith($poster, $other))
        ->post(route('channels.messages.store', $this->channel), ['body' => 'from the union'])
        ->assertRedirect(route('channels.show', $this->channel));

    $this->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canPost', true)
            ->where('messages.data.0.body', 'from the union'));
});

test('a Member with the view and post Permissions through Everyone alone can read and post', function () {
    everyoneGrants(Permission::ViewChannel, Permission::PostMessages);

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $this->channel), ['body' => 'hello'])
        ->assertSessionHasNoErrors();

    expect($this->channel->messages()->count())->toBe(1);
});

describe('the Owner', function () {
    beforeEach(function () {
        everyoneGrants();
        $this->actingAs(owner());
    });

    test('always sees every Channel', function () {
        $this->get(route('channels.show', $this->channel))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sidebar.categories.0.channels.0.name', 'lobby')
                ->where('canPost', true));
    });

    test('can always post', function () {
        $this->post(route('channels.messages.store', $this->channel), ['body' => 'mine'])
            ->assertSessionHasNoErrors();

        expect($this->channel->messages()->count())->toBe(1);
    });

    test('can always subscribe', function () {
        subscribeTo($this->channel)->assertOk();
    });
});

test('those who manage Channels still see an empty Category, so they can fill it', function () {
    Category::factory()->create(['name' => 'Empty']);
    everyoneGrants();

    $this->actingAs(owner())
        ->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page->has('sidebar.categories', 2));

    $this->actingAs(memberWith(Role::factory()->granting(Permission::ViewChannel)->create()))
        ->get(route('channels.show', $this->channel))
        ->assertInertia(fn (Assert $page) => $page
            ->has('sidebar.categories', 1)
            ->whereNot('sidebar.categories.0.name', 'Empty'));
});

test('a Member who loses the view Permission loses the Channel on the next request', function () {
    $viewers = Role::factory()->granting(Permission::ViewChannel)->create();
    everyoneGrants();
    $member = memberWith($viewers);

    $this->actingAs($member)->get(route('channels.show', $this->channel))->assertOk();

    $member->roles()->detach($viewers);

    $this->actingAs($member->fresh())->get(route('channels.show', $this->channel))->assertNotFound();
});
