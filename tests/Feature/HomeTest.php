<?php

use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

test('guests visiting / are redirected to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
});

test('members visiting / see the chat', function () {
    $this->actingAs(Member::factory()->create());

    $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
});

test('/dashboard redirects to /', function () {
    $this->get('/dashboard')->assertRedirect('/');
});

test('logging out leads to the login page, not a welcome page', function () {
    $this->actingAs(Member::factory()->create());

    $this->post(route('logout'))->assertRedirect('/');
    $this->get('/')->assertRedirect(route('login'));
});
