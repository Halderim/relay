<?php

test('links use https when a reverse proxy terminates TLS', function () {
    $response = $this->get('/dashboard', ['X-Forwarded-Proto' => 'https']);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://');
});

test('links use http when no reverse proxy is involved', function () {
    $response = $this->get('/dashboard');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('http://');
});
