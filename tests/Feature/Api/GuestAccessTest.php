<?php

use App\Models\User;

$protected = [
    'orders' => '/api/v1/orders',
    'current user' => '/api/v1/auth/user',
    'notifications' => '/api/v1/notifications',
    'an admin area' => '/api/v1/admin/dashboard',
    'the system area' => '/api/v1/admin/system/overview',
];

it('answers a guest with 401 and a message, even when the request does not ask for JSON', function (string $url): void {
    $plain = $this->get($url);

    $plain->assertUnauthorized()
        ->assertJsonPath('message', 'You need to sign in to continue.');
    expect($plain->headers->get('Location'))->toBeNull();

    $this->getJson($url)->assertUnauthorized();
})->with($protected);

it('also refuses a plain POST from a guest with 401 rather than redirecting', function (): void {
    $this->post('/api/v1/orders', [])->assertUnauthorized();
});

it('still lets a signed-in customer through on a plain request', function (): void {
    $this->actingAs(User::factory()->create(), 'sanctum')->get('/api/v1/orders')->assertOk();
});

it('keeps public routes public', function (): void {
    $this->get('/api/v1/config')->assertOk();
    $this->get('/api/v1/products')->assertOk();
});
