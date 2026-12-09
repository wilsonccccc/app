<?php

use Illuminate\Support\Facades\DB;

it('returns ok without auth', function () {
    $this->getJson('/api/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

it('returns 503 when the database is unreachable', function () {
    DB::shouldReceive('connection->getPdo')
        ->once()
        ->andThrow(new RuntimeException('connection refused'));

    $this->getJson('/api/health')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'error', 'database' => false]);
});
