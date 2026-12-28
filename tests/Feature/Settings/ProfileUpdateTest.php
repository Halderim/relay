<?php

use App\Models\JoinRequest;
use App\Models\Member;

test('profile page is displayed', function () {
    $member = Member::factory()->create();

    $response = $this
        ->actingAs($member)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $member = Member::factory()->create();

    $response = $this
        ->actingAs($member)
        ->patch(route('profile.update'), [
            'username' => 'New_Name',
            'display_name' => 'Test Member',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $member->refresh();

    expect($member->username)->toBe('new_name');
    expect($member->display_name)->toBe('Test Member');
    expect($member->email)->toBe('test@example.com');
    expect($member->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $member = Member::factory()->create();

    $response = $this
        ->actingAs($member)
        ->patch(route('profile.update'), [
            'username' => $member->username,
            'display_name' => 'Test Member',
            'email' => $member->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($member->refresh()->email_verified_at)->not->toBeNull();
});

test('member can delete their account', function () {
    $member = Member::factory()->create();

    $response = $this
        ->actingAs($member)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($member->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $member = Member::factory()->create();

    $response = $this
        ->actingAs($member)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($member->fresh())->not->toBeNull();
});

test('usernames must be unique', function () {
    $taken = Member::factory()->create(['username' => 'taken']);
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), [
            'username' => 'TAKEN',
            'display_name' => 'Test Member',
            'email' => $member->email,
        ])
        ->assertSessionHasErrors('username');
});

test('a Username is stored lowercase', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => '  Ada_L ', 'display_name' => 'Ada', 'email' => $member->email])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->username)->toBe('ada_l');
});

test('a Username follows the format rules', function (string $username) {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => $username, 'display_name' => 'Ada', 'email' => $member->email])
        ->assertSessionHasErrors('username');
})->with([
    'too short' => 'a',
    'too long' => str_repeat('a', 33),
    'hyphen' => 'ada-l',
    'space' => 'ada l',
    'accent' => 'adé',
    'reserved' => 'everyone',
]);

test('a Username held by a Join Request is taken', function () {
    JoinRequest::factory()->create(['username' => 'pending']);
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => 'pending', 'display_name' => 'Ada', 'email' => $member->email])
        ->assertSessionHasErrors('username');
});

test('keeping one\'s own Username is fine', function () {
    $member = Member::factory()->create(['username' => 'ada']);

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => 'ada', 'display_name' => 'New Name', 'email' => $member->email])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->display_name)->toBe('New Name');
});

test('a Display Name is required and free text', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => $member->username, 'display_name' => '', 'email' => $member->email])
        ->assertSessionHasErrors('display_name');

    $this->actingAs($member)
        ->patch(route('profile.update'), ['username' => $member->username, 'display_name' => 'Ádá 🚀 L.', 'email' => $member->email])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->display_name)->toBe('Ádá 🚀 L.');
});
