<?php

use Illuminate\Support\Facades\Redis;

test('reports up when the database and redis are reachable', function () {
    Redis::shouldReceive('connection->ping')->andReturn(true);

    $this->getJson('/up')
        ->assertOk()
        ->assertJson(['status' => 'up']);
});

test('reports down when redis is unreachable', function () {
    config(['app.debug' => false]);
    Redis::shouldReceive('connection->ping')->andThrow(new RuntimeException('Connection refused'));

    $this->getJson('/up')
        ->assertServerError()
        ->assertJson(['status' => 'down']);
});

test('reports down when the database is unreachable', function () {
    config(['app.debug' => false]);
    Redis::shouldReceive('connection->ping')->andReturn(true);
    config([
        'database.connections.unreachable' => [
            'driver' => 'sqlite',
            'database' => '/nonexistent/database.sqlite',
        ],
        'database.default' => 'unreachable',
    ]);

    $response = $this->getJson('/up');

    // Restore the default so RefreshDatabase rolls back the right connection.
    config(['database.default' => 'sqlite']);

    $response
        ->assertServerError()
        ->assertJson(['status' => 'down']);
});
