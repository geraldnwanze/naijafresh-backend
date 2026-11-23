<?php

use App\Models\User;

function tryLogin(string $email, string $password = 'wrong-password', string $address = '203.0.113.10', ?string $forwardedFor = null)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])
        ->withHeaders($forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor])
        ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
}

describe('guessing one account', function (): void {
    it('is stopped after five failures, with a clear message and a wait time', function (): void {
        User::factory()->create(['email' => 'target@example.com', 'password' => 'right-password']);

        foreach (range(1, 5) as $_) {
            tryLogin('target@example.com')->assertUnprocessable();
        }

        $blocked = tryLogin('target@example.com', 'right-password')->assertStatus(429);

        expect($blocked->json('message'))->toContain('Too many sign-in attempts')
            ->and((int) $blocked->headers->get('Retry-After'))->toBeGreaterThan(0);
    });

    it('treats the email the same however it is typed', function (): void {
        foreach (range(1, 5) as $_) {
            tryLogin('  Target@Example.COM ');
        }

        tryLogin('target@example.com')->assertStatus(429);
    });

    it('cannot be reset by changing address or forging X-Forwarded-For', function (): void {
        foreach (range(1, 5) as $n) {
            tryLogin('forged@example.com', 'wrong', "198.51.100.{$n}", "9.9.9.{$n}")->assertUnprocessable();
        }

        // Every attempt came from a "different visitor", yet the account is protected.
        tryLogin('forged@example.com', 'wrong', '198.51.100.99', '9.9.9.99')->assertStatus(429);
        tryLogin('forged@example.com', 'wrong', '203.0.113.1')->assertStatus(429);
    });

    it('does not count attempts that succeed, and a success clears earlier failures', function (): void {
        User::factory()->create(['email' => 'forgetful@example.com', 'password' => 'right-password']);

        foreach (range(1, 4) as $_) {
            tryLogin('forgetful@example.com')->assertUnprocessable();
        }
        tryLogin('forgetful@example.com', 'right-password')->assertOk();

        foreach (range(1, 4) as $_) {
            tryLogin('forgetful@example.com')->assertUnprocessable();
        }
        tryLogin('forgetful@example.com', 'right-password')->assertOk();
    });

    it('does not lock out other people who share the address', function (): void {
        foreach (range(1, 5) as $_) {
            tryLogin('someone@example.com');
        }
        tryLogin('someone@example.com')->assertStatus(429);

        User::factory()->create(['email' => 'neighbour@example.com', 'password' => 'neighbour-pass']);
        tryLogin('neighbour@example.com', 'neighbour-pass')->assertOk();
    });

    it('can be loosened by configuration', function (): void {
        config()->set('naijafresh.auth.login_per_account', 2);

        tryLogin('config@example.com');
        tryLogin('config@example.com');
        tryLogin('config@example.com')->assertStatus(429);
    });
});

describe('floods from one address', function (): void {
    it('are capped loosely across many accounts', function (): void {
        config()->set('naijafresh.auth.login_per_address', 8);

        foreach (range(1, 8) as $i) {
            tryLogin("person{$i}@example.com")->assertUnprocessable();
        }

        tryLogin('person9@example.com')->assertStatus(429);
        tryLogin('person9@example.com', 'wrong', '198.51.100.8')->assertUnprocessable();
    });

    it('apply to sign-up too', function (): void {
        config()->set('naijafresh.auth.register_per_address', 4);

        foreach (range(1, 4) as $_) {
            test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])
                ->postJson('/api/v1/auth/register', [])
                ->assertUnprocessable();
        }

        test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])->postJson('/api/v1/auth/register', [])->assertStatus(429);
        test()->withServerVariables(['REMOTE_ADDR' => '198.51.100.40'])->postJson('/api/v1/auth/register', [])->assertUnprocessable();
    });
});
