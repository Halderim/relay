<?php

use App\Access\Permission;
use App\Filament\Pages\Settings;
use App\Models\Member;
use App\Models\Role;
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

test('Members without the Admin Panel Permission are refused', function (string $path) {
    $this->actingAs(Member::factory()->create())->get($path)->assertForbidden();
})->with(['/admin', '/admin/settings', '/admin/roles', '/admin/members']);

test('Members without the Admin Panel Permission cannot use the Settings page', function () {
    $this->actingAs(Member::factory()->create());

    Livewire::test(Settings::class)->assertForbidden();
});

test('a Member whose Role grants the Admin Panel Permission can open the Admin Panel and its Settings', function () {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()));

    $this->get('/admin')->assertOk();
    $this->get('/admin/settings')->assertOk();
});

test('a Role without the Admin Panel Permission does not open the Admin Panel', function () {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::ManageRoles, Permission::BanMembers)->create()))
        ->get('/admin')
        ->assertForbidden();
});

test('granting the Admin Panel Permission to Everyone lets every Member in', function () {
    $everyone = Role::everyone();
    $everyone->permissions = [...$everyone->permissions, Permission::AccessAdminPanel->value];
    $everyone->save();

    $this->actingAs(Member::factory()->create())->get('/admin')->assertOk();
});

test('the Owner can open the Admin Panel without holding any Role', function () {
    expect(owner()->roles)->toBeEmpty();

    $this->actingAs(owner())->get('/admin')->assertOk();
});

test('opening the Admin Panel does not by itself allow managing Roles or Members', function (string $path) {
    $this->actingAs(memberWith(Role::factory()->granting(Permission::AccessAdminPanel)->create()))
        ->get($path)
        ->assertForbidden();
})->with(['/admin/roles', '/admin/members']);
