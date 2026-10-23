<?php

use App\Filament\Pages\Settings;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(owner());
});

test('the Settings page shows the current Instance name', function () {
    $this->get('/admin/settings')->assertOk();

    Livewire::test(Settings::class)->assertFormSet(['instance_name' => 'Chat']);
});

test('the Owner can rename the Instance and the change shows on the next request', function () {
    // Reading the name first puts the Settings in the cache.
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('name', 'Chat'));

    Livewire::test(Settings::class)
        ->fillForm(['instance_name' => 'Book Club'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('name', 'Book Club'));
    $this->get('/admin')->assertSee('Book Club');
});

test('the Instance name is validated', function (string $name) {
    Livewire::test(Settings::class)
        ->fillForm(['instance_name' => $name])
        ->call('save')
        ->assertHasFormErrors(['instance_name']);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('name', 'Chat'));
})->with([
    'empty' => '',
    'too long' => str_repeat('a', 101),
]);
