<?php

use function Pest\Laravel\get;

it('returns live health status', function () {
    get('/health/live')
        ->assertOk()
        ->assertJson(['status' => 'live']);
});

it('returns ready health status when database is reachable', function () {
    get('/health/ready')
        ->assertOk()
        ->assertJson(['status' => 'ready']);
});
