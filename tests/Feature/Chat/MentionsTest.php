<?php

use App\Access\Permission;
use App\Chat\Mentions;
use App\Events\MemberMentioned;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Invite;
use App\Models\Member;
use App\Models\Mention;
use App\Models\Message;
use App\Models\Role;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Event::fake([MemberMentioned::class]);
    $this->channel = Channel::factory()->create();
    $this->ada = Member::factory()->create(['username' => 'ada']);
    $this->bob = Member::factory()->create(['username' => 'bob']);
});

function post(Channel $channel, string $body): void
{
    test()->post(route('channels.messages.store', $channel), ['body' => $body])->assertSessionHasNoErrors();
}

/**
 * @return list<int>
 */
function mentionedIn(MemberMentioned $event): array
{
    return $event->memberIds;
}

describe('parsing', function () {
    test('finds @names outside code and words', function (string $body, array $names) {
        expect(app(Mentions::class)->names($body))->toBe($names);
    })->with([
        'one' => ['hi @ada', ['ada']],
        'case and punctuation' => ['@Ada, @BOB!', ['ada', 'bob']],
        'role name with hyphens' => ['ping @event-team.', ['event-team']],
        'trailing hyphen' => ['@ada- yes', ['ada']],
        'repeated' => ['@ada @ada', ['ada']],
        'email address' => ['mail ada@example.com', []],
        'inline code' => ['use `@ada` here', []],
        'code block' => ["```\n@ada\n```\nand @bob", ['bob']],
        'url path' => ['https://example.com/@ada', []],
        'double at' => ['@@ada', []],
    ]);

    // markdown.test.ts checks that the client highlights the same names.
    test('finds the names the client highlights', function (string $body, array $names) {
        expect(app(Mentions::class)->names($body))->toBe($names);
    })->with(function () {
        $cases = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/mentions.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($cases as $case) {
            yield $case['name'] => [$case['body'], $case['names']];
        }
    });

    test('a name in code inside a list notifies nobody', function () {
        $this->actingAs($this->bob);

        post($this->channel, "- run this:\n  ```\n  @ada\n  ```");

        expect(Message::query()->sole()->mentions)->toBeEmpty();
        Event::assertNotDispatched(MemberMentioned::class);
    });

    test('stores Mentions of Members when the Message is written', function () {
        $this->actingAs($this->bob);

        post($this->channel, 'hey @ada and @nobody');

        $message = Message::query()->sole();
        expect($message->mentions->pluck('member_id')->all())->toBe([$this->ada->id])
            ->and($message->mentions->pluck('role_id')->filter()->all())->toBe([]);
    });

    test('the Message shows who it Mentions', function () {
        $this->actingAs($this->bob);
        post($this->channel, 'hey @ada');

        $this->get(route('channels.show', $this->channel))
            ->assertInertia(fn (Assert $page) => $page
                ->where('messages.data.0.mentions.member_ids', [$this->ada->id])
                ->where('messages.data.0.mentions.role_ids', []));
    });

    test('editing re-parses the Mentions and notifies only the newly Mentioned', function () {
        $carol = Member::factory()->create(['username' => 'carol']);
        $this->actingAs($this->bob);
        post($this->channel, 'hey @ada');
        $message = Message::query()->sole();
        Event::fake([MemberMentioned::class]);

        $this->patchJson(route('channels.messages.update', [$this->channel, $message]), ['body' => 'hey @ada and @carol'])->assertOk();
        $this->patchJson(route('channels.messages.update', [$this->channel, $message]), ['body' => 'hey @carol'])->assertOk();

        expect($message->fresh()->mentions->pluck('member_id')->all())->toBe([$carol->id]);
        Event::assertDispatchedTimes(MemberMentioned::class, 1);
        Event::assertDispatched(MemberMentioned::class, fn (MemberMentioned $event): bool => mentionedIn($event) === [$carol->id]);
    });

    test('nobody can register the Username everyone, which Mentions the Everyone Role', function () {
        $invite = Invite::factory()->create();

        $this->post(route('invites.register', $invite->code), registration(['username' => 'everyone']))
            ->assertSessionHasErrors('username');
    });
});

describe('notifying', function () {
    test('a Mentioned Member is notified on their own channel with an excerpt', function () {
        $this->actingAs($this->bob);

        post($this->channel, 'hey @ada, lunch?');

        Event::assertDispatched(MemberMentioned::class, function (MemberMentioned $event): bool {
            $payload = $event->broadcastWith();

            return mentionedIn($event) === [$this->ada->id]
                && $event->broadcastOn()[0]->name === 'private-members.'.$this->ada->id
                && $event->broadcastAs() === 'mention.received'
                && $payload['type'] === 'channel' && $payload['id'] === $this->channel->id
                && $payload['name'] === $this->channel->name
                && $payload['excerpt'] === 'hey @ada, lunch?'
                && $payload['author'] === $this->bob->display_name;
        });
    });

    test('Mentioning oneself notifies nobody', function () {
        $this->actingAs($this->ada);

        post($this->channel, 'note to self @ada');

        Event::assertNotDispatched(MemberMentioned::class);
    });

    test('a Member who cannot view the Channel is not notified', function () {
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
        $insiders = Role::factory()->create();
        ChannelOverride::factory()->for($this->channel)->for($insiders)->create(['allow' => [Permission::ViewChannel->value]]);
        $this->bob->roles()->attach($insiders);
        $this->actingAs($this->bob->fresh());

        post($this->channel, 'hey @ada');

        Event::assertNotDispatched(MemberMentioned::class);
    });
});

describe('Role Mentions', function () {
    beforeEach(function () {
        $this->team = Role::factory()->create(['name' => 'Event Team']);
        $this->ada->roles()->attach($this->team);
    });

    test('with the Mention Roles Permission, the Role is stored and its Members notified', function () {
        $this->actingAs(memberWith(Role::factory()->granting(Permission::MentionRoles)->create()));

        post($this->channel, 'paging @event-team');

        expect(Mention::query()->sole()->role_id)->toBe($this->team->id);
        Event::assertDispatched(MemberMentioned::class, fn (MemberMentioned $event): bool => mentionedIn($event) === [$this->ada->id]);
    });

    test('without the Permission, the Role is not stored and nobody is notified', function () {
        $this->actingAs($this->bob);

        post($this->channel, 'paging @event-team');

        expect(Mention::query()->count())->toBe(0);
        Event::assertNotDispatched(MemberMentioned::class);
    });

    test('the Permission is checked in the Channel, so an override can take it away', function () {
        $this->actingAs(memberWith(Role::factory()->granting(Permission::MentionRoles)->create()));
        ChannelOverride::factory()->for($this->channel)->for(Role::everyone())->create(['deny' => [Permission::MentionRoles->value]]);

        post($this->channel, 'paging @event-team');

        expect(Mention::query()->count())->toBe(0);
    });

    test('@everyone Mentions everyone who can view the Channel', function () {
        $this->actingAs(owner());

        post($this->channel, 'meeting at 3, @everyone');

        Event::assertDispatched(MemberMentioned::class, function (MemberMentioned $event): bool {
            $ids = mentionedIn($event);
            sort($ids);

            return $ids === [$this->ada->id, $this->bob->id];
        });
    });

    test('a Username wins over a Role of the same name', function () {
        Role::factory()->create(['name' => 'Bob']);
        $this->actingAs(owner());

        post($this->channel, 'hi @bob');

        expect(Mention::query()->sole()->member_id)->toBe($this->bob->id);
    });
});
