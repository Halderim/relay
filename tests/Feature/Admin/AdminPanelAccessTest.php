<?php

use App\Filament\Pages\Settings;
use App\Models\Member;
use Livewire\Livewire;

test('guests are sent to the login page', function () {
    $this->get('/admin')->assertRedirect(route('login'));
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
