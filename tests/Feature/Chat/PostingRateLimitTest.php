<?php

use App\Models\Channel;
use App\Models\Member;
use Illuminate\Support\Carbon;

test('a Member who posts too fast is refused until the burst limit has passed', function () {
    // Frozen, so a slow machine can't turn "5 seconds" into "4".
    $this->freezeTime();
    $channel = Channel::factory()->create();
    $this->actingAs(Member::factory()->create());

    foreach (range(1, 5) as $i) {
        $this->post(route('channels.messages.store', $channel), ['body' => "message {$i}"])
            ->assertSessionHasNoErrors();
    }

    $this->post(route('channels.messages.store', $channel), ['body' => 'one too many'])
        ->assertSessionHasErrors(['body' => 'You are posting too fast. Try again in 5 seconds.']);

    expect($channel->messages()->count())->toBe(5);

    $this->travel(6)->seconds();

    $this->post(route('channels.messages.store', $channel), ['body' => 'calm again'])
        ->assertSessionHasNoErrors();

    expect($channel->messages()->count())->toBe(6);
});

test('a Member is limited to 30 Messages a minute even when posting slowly enough for the burst limit', function () {
    Carbon::setTestNow(now()->startOfMinute());
    $channel = Channel::factory()->create();
    $this->actingAs(Member::factory()->create());

    foreach (range(1, 30) as $i) {
        if ($i % 5 === 1 && $i > 1) {
            $this->travel(6)->seconds();
        }

        $this->post(route('channels.messages.store', $channel), ['body' => "message {$i}"])
            ->assertSessionHasNoErrors();
    }

    $this->travel(6)->seconds();

    $this->post(route('channels.messages.store', $channel), ['body' => 'one too many'])
        ->assertSessionHasErrors('body');

    expect($channel->messages()->count())->toBe(30);
});

test('the posting limit applies to each Member separately', function () {
    $channel = Channel::factory()->create();

    $this->actingAs(Member::factory()->create());
    foreach (range(1, 5) as $i) {
        $this->post(route('channels.messages.store', $channel), ['body' => "message {$i}"]);
    }

    $this->actingAs(Member::factory()->create())
        ->post(route('channels.messages.store', $channel), ['body' => 'my first'])
        ->assertSessionHasNoErrors();

    expect($channel->messages()->count())->toBe(6);
});
