<?php

use App\Models\Category;
use App\Models\Channel;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

test('the Owner can create a Category', function () {
    $this->actingAs(owner())
        ->post(route('categories.store'), ['name' => 'General'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebar.categories.0.name', 'General')
            ->where('sidebar.categories.0.channels', []));
});

test('the Owner can create a Channel in a Category and is taken to it', function () {
    $category = Category::factory()->create();

    $response = $this->actingAs(owner())->post(route('channels.store'), [
        'category_id' => $category->id,
        'name' => 'lobby',
        'description' => 'Say hello',
    ]);

    $channel = Channel::query()->sole();
    $response->assertRedirect(route('channels.show', $channel));

    $this->get(route('channels.show', $channel))
        ->assertInertia(fn (Assert $page) => $page
            ->component('channels/Show')
            ->where('channel.name', 'lobby')
            ->where('channel.description', 'Say hello')
            ->where('sidebar.categories.0.channels.0.name', 'lobby'));
});

test('Categories and their Channels appear in the sidebar in the order they were created', function () {
    $this->actingAs(owner());

    $this->post(route('categories.store'), ['name' => 'Text']);
    $this->post(route('categories.store'), ['name' => 'Games']);
    [$text, $games] = Category::query()->orderBy('id')->get();

    $this->post(route('channels.store'), ['category_id' => $games->id, 'name' => 'chess']);
    $this->post(route('channels.store'), ['category_id' => $text->id, 'name' => 'general']);
    $this->post(route('channels.store'), ['category_id' => $text->id, 'name' => 'random']);

    $this->actingAs(Member::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('channels.show', Channel::query()->where('name', 'general')->sole()));

    $this->get(route('channels.show', Channel::query()->where('name', 'chess')->sole()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebar.categories', [
                ['id' => $text->id, 'name' => 'Text', 'channels' => [
                    ['id' => Channel::query()->where('name', 'general')->value('id'), 'name' => 'general'],
                    ['id' => Channel::query()->where('name', 'random')->value('id'), 'name' => 'random'],
                ]],
                ['id' => $games->id, 'name' => 'Games', 'channels' => [
                    ['id' => Channel::query()->where('name', 'chess')->value('id'), 'name' => 'chess'],
                ]],
            ]));
});

test('the sidebar follows the stored position of Categories and Channels', function () {
    $second = Category::factory()->create(['name' => 'Second', 'position' => 2]);
    $first = Category::factory()->create(['name' => 'First', 'position' => 1]);
    Channel::factory()->for($first)->create(['name' => 'b', 'position' => 5]);
    Channel::factory()->for($first)->create(['name' => 'a', 'position' => 3]);
    Channel::factory()->for($second)->create(['name' => 'c', 'position' => 0]);

    $this->actingAs(Member::factory()->create())
        ->get(route('channels.show', Channel::query()->where('name', 'c')->sole()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebar.categories.0.name', 'First')
            ->where('sidebar.categories.0.channels.0.name', 'a')
            ->where('sidebar.categories.0.channels.1.name', 'b')
            ->where('sidebar.categories.1.name', 'Second'));
});

test('a Member who is not the Owner cannot create Categories or Channels', function () {
    $category = Category::factory()->create();

    $this->actingAs(Member::factory()->create());

    $this->post(route('categories.store'), ['name' => 'Mine'])->assertForbidden();
    $this->post(route('channels.store'), ['category_id' => $category->id, 'name' => 'mine'])->assertForbidden();

    expect(Category::query()->count())->toBe(1)
        ->and(Channel::query()->count())->toBe(0);
});

test('only the Owner is offered Channel management in the sidebar', function () {
    $this->actingAs(owner())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebar.canManageChannels', true));

    $this->actingAs(Member::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('sidebar.canManageChannels', false));
});

test('guests cannot create Categories or Channels', function () {
    $category = Category::factory()->create();

    $this->post(route('categories.store'), ['name' => 'Mine'])->assertRedirect(route('login'));
    $this->post(route('channels.store'), ['category_id' => $category->id, 'name' => 'mine'])->assertRedirect(route('login'));
});

test('a Category needs a name', function (array $input) {
    $this->actingAs(owner())
        ->post(route('categories.store'), $input)
        ->assertSessionHasErrors('name');

    expect(Category::query()->count())->toBe(0);
})->with([
    'missing' => [[]],
    'blank' => [['name' => '   ']],
    'too long' => [['name' => str_repeat('a', 101)]],
]);

test('a Channel needs a name and an existing Category', function (array $input, string $field) {
    $category = Category::factory()->create();

    $this->actingAs(owner())
        ->post(route('channels.store'), [
            'category_id' => $category->id,
            'name' => 'lobby',
            ...$input,
        ])
        ->assertSessionHasErrors($field);

    expect(Channel::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 101)], 'name'],
    'no Category' => [['category_id' => null], 'category_id'],
    'unknown Category' => [['category_id' => 999], 'category_id'],
    'description too long' => [['description' => str_repeat('a', 1025)], 'description'],
]);

test('the chat home shows the empty state while there are no Channels', function () {
    $this->actingAs(Member::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('sidebar.categories', []));
});

test('an unknown Channel is not found', function () {
    $this->actingAs(Member::factory()->create())
        ->get(route('channels.show', 999))
        ->assertNotFound();
});
