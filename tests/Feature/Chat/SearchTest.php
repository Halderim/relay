<?php

use App\Access\Permission;
use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\DirectConversation;
use App\Models\Member;
use App\Models\Message;
use App\Models\Role;
use App\Search\MessageSearchEngine;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->ada = Member::factory()->create(['display_name' => 'Ada']);
    $this->bob = Member::factory()->create(['display_name' => 'Bob']);
    $this->general = Channel::factory()->create(['name' => 'general']);
});

/**
 * The ids of the Messages a search finds for the Member.
 *
 * @return array<int, int>
 */
function found(Member $member, string $query): array
{
    $ids = [];
    test()->actingAs($member)->get(route('search', ['q' => $query]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $page->component('search/Index');
            $ids = array_column($page->toArray()['props']['results']['items'] ?? [], 'id');
        });

    return $ids;
}

function said(Member $author, string $body, Channel|DirectConversation $where): Message
{
    $factory = Message::factory()->for($author, 'author');

    return ($where instanceof Channel ? $factory->for($where) : $factory->inDirect($where))->create(['body' => $body]);
}

test('Members find Messages by their text, newest first', function () {
    $older = said($this->bob, 'the deployment is done', $this->general);
    $newer = said($this->bob, 'another deployment tonight', $this->general);
    said($this->bob, 'lunch?', $this->general);

    expect(found($this->ada, 'deployment'))->toBe([$newer->id, $older->id]);
});

test('results never include Channels the Member can\'t view', function () {
    $secret = Channel::factory()->create(['name' => 'secret']);
    ChannelOverride::factory()->for($secret)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
    $visible = said($this->bob, 'budget numbers', $this->general);
    said($this->bob, 'budget numbers, confidential', $secret);

    expect(found($this->ada, 'budget'))->toBe([$visible->id]);
});

test('a Channel Override that allows a Role to view brings its Messages into that Role\'s results', function () {
    $insiders = Role::factory()->create();
    $insider = memberWith($insiders);
    $secret = Channel::factory()->create();
    ChannelOverride::factory()->for($secret)->for(Role::everyone())->create(['deny' => [Permission::ViewChannel->value]]);
    ChannelOverride::factory()->for($secret)->for($insiders)->create(['allow' => [Permission::ViewChannel->value]]);
    $message = said($this->bob, 'insider plans', $secret);

    expect(found($insider, 'plans'))->toBe([$message->id])
        ->and(found($this->ada, 'plans'))->toBe([]);
});

test('results never include Direct Conversations the Member isn\'t part of', function () {
    $theirs = DirectConversation::factory()->between($this->bob, Member::factory()->create())->create();
    $ours = DirectConversation::factory()->between($this->ada, $this->bob)->create();
    $mine = said($this->bob, 'surprise party', $ours);
    said($this->bob, 'surprise party, don\'t tell Ada', $theirs);

    expect(found($this->ada, 'surprise'))->toBe([$mine->id]);
});

test('leaving a Direct Conversation takes its Messages out of one\'s results', function () {
    $conversation = DirectConversation::factory()->between($this->ada, $this->bob, Member::factory()->create())->create();
    said($this->bob, 'quarterly review', $conversation);
    expect(found($this->ada, 'quarterly'))->toHaveCount(1);

    $this->actingAs($this->ada)->delete(route('direct.leave', $conversation));

    expect(found($this->ada, 'quarterly'))->toBe([]);
});

test('Messages of Members one Blocked are left out', function () {
    $this->ada->blocking()->attach($this->bob->id, ['created_at' => now()]);
    said($this->bob, 'meeting at noon', $this->general);
    $eve = said(Member::factory()->create(), 'meeting moved', $this->general);

    expect(found($this->ada, 'meeting'))->toBe([$eve->id]);
});

test('a result links to the Message in its conversation', function () {
    $message = said($this->bob, 'see the roadmap', $this->general);
    $conversation = DirectConversation::factory()->between($this->ada, $this->bob)->create();
    $direct = said($this->bob, 'roadmap draft attached', $conversation);

    $this->actingAs($this->ada)->get(route('search', ['q' => 'roadmap']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.items.0.url', route('direct.show', [$conversation->id, 'message' => $direct->id]).'#message-'.$direct->id)
            ->where('results.items.0.conversation.name', 'Bob')
            ->where('results.items.1.url', route('channels.show', [$this->general->id, 'message' => $message->id]).'#message-'.$message->id)
            ->where('results.items.1.conversation.name', '#general')
            ->where('results.items.1.author.display_name', 'Bob'));
});

test('opening that link loads the history back to the Message and marks it', function () {
    $target = said($this->bob, 'the needle', $this->general);
    Message::factory()->count(80)->for($this->general)->create();

    $this->actingAs($this->ada)->get(route('channels.show', [$this->general, 'message' => $target->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('focusId', $target->id)
            ->where('messages.data', fn ($messages) => collect($messages)->contains('id', $target->id)));
});

test('a focus on a Message of another conversation is ignored', function () {
    $elsewhere = said($this->bob, 'elsewhere', Channel::factory()->create());

    $this->actingAs($this->ada)->get(route('channels.show', [$this->general, 'message' => $elsewhere->id]))
        ->assertInertia(fn (Assert $page) => $page->where('focusId', null));
});

test('queries shorter than two characters search nothing', function () {
    said($this->bob, 'a', $this->general);

    $this->actingAs($this->ada)->get(route('search', ['q' => 'a']))
        ->assertInertia(fn (Assert $page) => $page->where('results', null));
});

test('the MariaDB query requires every word as a prefix and drops the user\'s own operators, stopwords and short words', function () {
    expect(MessageSearchEngine::booleanQuery('deploy  server'))->toBe('+deploy* +server*')
        ->and(MessageSearchEngine::booleanQuery('-secret +"x" (ab) foo*bar'))->toBe('+secret* +foo* +bar*')
        ->and(MessageSearchEngine::booleanQuery('meet WITH the team'))->toBe('+meet* +team*')
        ->and(MessageSearchEngine::booleanQuery('a ab the'))->toBe('');
});
