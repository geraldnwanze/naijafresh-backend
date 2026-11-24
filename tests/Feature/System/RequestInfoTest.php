<?php

use App\Models\User;

it('shows a super admin how their own request arrived', function (): void {
    $response = $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders([
            'X-Forwarded-For' => '203.0.113.5, 172.70.1.1',
            'CF-Connecting-IP' => '203.0.113.5',
            'X-Forwarded-Proto' => 'https',
        ])
        ->getJson('/api/v1/admin/system/request-info')
        ->assertOk();

    expect($response->json('data.remote_addr'))->toBe('10.0.0.1')
        ->and($response->json('data.forwarded_for_entries'))->toBe(['203.0.113.5', '172.70.1.1'])
        ->and($response->json('data.headers.CF-Connecting-IP'))->toBe('203.0.113.5')
        ->and($response->json('data.headers.X-Forwarded-Proto'))->toBe('https')
        ->and($response->json('data'))->toHaveKeys(['seen_ip', 'seen_ips', 'secure']);
});

it('never echoes credentials or cookies back', function (): void {
    $response = $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->withHeaders(['Authorization' => 'Bearer secret-token-value', 'Cookie' => 'session=secret-cookie-value'])
        ->getJson('/api/v1/admin/system/request-info')
        ->assertOk();

    expect($response->getContent())->not->toContain('secret-token-value')
        ->and($response->getContent())->not->toContain('secret-cookie-value');
});

it('leaves out headers that were not sent', function (): void {
    $headers = $this->actingAs(User::factory()->superAdmin()->create(), 'sanctum')
        ->getJson('/api/v1/admin/system/request-info')
        ->json('data.headers');

    expect($headers)->not->toHaveKeys(['X-Forwarded-For', 'CF-Connecting-IP', 'True-Client-IP']);
});
