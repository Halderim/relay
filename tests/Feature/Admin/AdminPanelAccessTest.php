<?php

use App\Filament\Pages\Settings;
use App\Models\Member;
use Livewire\Livewire;

test('guests are sent to the login page', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

test('logging in from the chat client after being sent away from the Admin Panel returns with a full page load', function () {
    $this->get('/admin')->assertRedirect(route('login'));

    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('login.store'), ['email' => owner()->email, 'password' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/admin'));
});

test('logging in from the chat client without a pending Admin Panel visit stays in the chat client', function () {
    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('login.store'), ['email' => owner()->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));
});

test('the Owner can open the Admin Panel', function () {
    $this->actingAs(owner())->get('/admin')->assertOk();
});

test('Members who are not the Owner are refused', function (string $path) {
    $this->actingAs(Member::factory()->create())->get($path)->assertForbidden();
})->with(['/admin', '/admin/settings']);

test('Members who are not the Owner cannot use the Settings page', function () {
    $this->actingAs(Member::factory()->create());

    Livewire::test(Settings::class)->assertForbidden();
});
