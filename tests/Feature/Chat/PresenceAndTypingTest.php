<?php

use App\Access\Permission;
use App\Events\MemberTyping;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Role;
use App\Settings\Setting;
use App\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

describe('presence', function () {
    beforeEach(fn () => useReverb());

    function authorisePresence(): TestResponse
    {
        return test()->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'presence-instance']);
    }

    test('a Member joins the Instance-wide presence channel and shares their name', function () {
        $member = Member::factory()->create(['username' => 'ada', 'display_name' => 'Ada L.']);

        $response = $this->actingAs($member)->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'presence-instance'])->assertOk();

        expect(json_decode($response->json('channel_data'), true))->toBe([
            'user_id' => (string) $member->id,
            'user_info' => ['id' => $member->id, 'username' => 'ada', 'display_name' => 'Ada L.'],
        ]);
    });

    test('the presence channel shares nothing private', function () {
        $this->actingAs(Member::factory()->create());

        $info = json_decode(authorisePresence()->json('channel_data'), true)['user_info'];

        expect(array_keys($info))->toBe(['id', 'username', 'display_name']);
    });

    test('a Member who hasn\'t verified their email is refused', function () {
        $this->actingAs(Member::factory()->unverified()->create());

        authorisePresence()->assertForbidden();
    });

    test('guests are refused', function () {
        authorisePresence()->assertForbidden();
    });
});

describe('typing', function () {
    beforeEach(function () {
        Event::fake([MemberTyping::class]);
        $this->channel = Channel::factory()->create();
        $this->member = Member::factory()->create(['display_name' => 'Ada']);
        $this->actingAs($this->member);
    });

    test('typing is told to the Channel with the authenticated Member\'s name', function () {
        $this->postJson(route('channels.typing', $this->channel))->assertNoContent();

        Event::assertDispatched(MemberTyping::class, fn (MemberTyping $event): bool => $event->broadcastOn()->name === 'private-channels.'.$this->channel->id
            && $event->broadcastAs() === 'typing'
            && $event->broadcastWith() === ['member' => ['id' => $this->member->id, 'display_name' => 'Ada']]);
    });

    test('only Members who may post can say they\'re typing', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::PostMessages->value]]);

        $this->postJson(route('channels.typing', $this->channel))->assertForbidden();

        Event::assertNotDispatched(MemberTyping::class);
    });

    test('a Channel the Member can\'t see is not found', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);

        $this->postJson(route('channels.typing', $this->channel))->assertNotFound();
    });

    test('typing events are rate limited', function () {
        foreach (range(1, 40) as $i) {
            $this->postJson(route('channels.typing', $this->channel))->assertNoContent();
        }

        $this->postJson(route('channels.typing', $this->channel))->assertTooManyRequests();
    });
});

describe('member list', function () {
    test('the Channel lists everyone who can see it, by name', function () {
        $channel = Channel::factory()->create();
        $bob = Member::factory()->create(['display_name' => 'bob']);
        $ada = Member::factory()->create(['display_name' => 'Ada']);
        $insiders = Role::factory()->create();
        $ada->roles()->attach($insiders);
        ChannelOverride::factory()->for($channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
        ChannelOverride::factory()->for($channel)->for($insiders)->create(['allow' => [Permission::ViewChannel->value]]);
        $owner = owner();

        $this->actingAs($ada->fresh())
            ->get(route('channels.show', $channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('members', [
                    ['id' => $ada->id, 'username' => $ada->username, 'display_name' => 'Ada', 'avatar' => null, 'rank' => $insiders->rank],
                    ['id' => $owner->id, 'username' => $owner->username, 'display_name' => $owner->display_name, 'avatar' => null, 'rank' => PHP_INT_MAX],
                ]));

        expect($bob->can('view', $channel))->toBeFalse();
    });
});

describe('idle time', function () {
    test('the client learns after how many minutes a Member is idle, from the Settings', function () {
        $this->actingAs(Member::factory()->create());

        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('presence.idleAfterMinutes', 5));

        app(Settings::class)->set(Setting::IdleAfterMinutes, 15);
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('presence.idleAfterMinutes', 15));
    });

    test('the Admin Panel sets it within bounds', function () {
        $this->actingAs(owner());

        Livewire\Livewire::test(App\Filament\Pages\Settings::class)
            ->fillForm(['idle_after_minutes' => 10])
            ->call('save')
            ->assertHasNoFormErrors();
        expect(app(Settings::class)->int(Setting::IdleAfterMinutes))->toBe(10);

        Livewire\Livewire::test(App\Filament\Pages\Settings::class)
            ->fillForm(['idle_after_minutes' => 0])
            ->call('save')
            ->assertHasFormErrors(['idle_after_minutes']);
    });
});

test('presence and the Member channel listen in the app layout, not in the sidebar', function () {
    // On a phone the sidebar is a drawer that isn't rendered while closed (ticket 43).
    $layout = file_get_contents(resource_path('js/layouts/app/AppSidebarLayout.vue'));
    $sidebar = collect(['components/AppSidebar.vue', 'components/chat/ChannelNav.vue', 'components/chat/DirectNav.vue'])
        ->map(fn (string $path): string => file_get_contents(resource_path("js/{$path}")))
        ->implode("\n");

    expect($layout)->toContain('<PresenceTracker />', '<MemberEvents />')
        ->and($sidebar)->not->toContain('PresenceTracker')
        ->and($sidebar)->not->toContain('MemberEvents');
});
