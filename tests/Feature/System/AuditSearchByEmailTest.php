<?php

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;

beforeEach(function (): void {
    $this->super = User::factory()->superAdmin()->create(['name' => 'Owner', 'email' => 'owner@naijafresh.test']);
    $this->member = User::factory()->create(['name' => 'Tola Buyer', 'email' => 'tola.buyer@example.com']);

    // A real, audited change to an account: the super admin promotes the member.
    $this->actingAs($this->super, 'sanctum')
        ->putJson("/api/v1/admin/system/users/{$this->member->id}/role", ['role' => 'admin'])
        ->assertOk();
});

function auditSearch(string $term): array
{
    return test()->actingAs(test()->super, 'sanctum')
        ->getJson('/api/v1/admin/system/audit-logs?search='.urlencode($term))
        ->assertOk()
        ->json('data');
}

it('finds a change made to an account by the account owner\'s email', function (): void {
    $found = auditSearch('tola.buyer@example.com');

    expect($found)->toHaveCount(1)
        ->and($found[0]['model'])->toBe('User')
        ->and($found[0]['label'])->toBe('Tola Buyer');
});

it('matches part of the email, in any case', function (): void {
    expect(auditSearch('TOLA.BUYER'))->toHaveCount(1)
        ->and(auditSearch('@example.com'))->toHaveCount(1);
});

it('still finds the same change by the account name and by who made it', function (): void {
    expect(auditSearch('Tola Buyer'))->toHaveCount(1)
        ->and(auditSearch('owner@naijafresh.test'))->toHaveCount(1);
});

it('finds nothing for an email that has no audited changes', function (): void {
    User::factory()->create(['email' => 'nobody@example.com']);

    expect(auditSearch('nobody@example.com'))->toBe([]);
});

it('does not match a record of another type that happens to share the account\'s id', function (): void {
    AuditLog::factory()->create([
        'auditable_type' => Product::class,
        'auditable_id' => $this->member->id,
        'auditable_label' => 'Fresh Tomatoes',
    ]);

    $found = auditSearch('tola.buyer@example.com');

    expect($found)->toHaveCount(1)
        ->and($found[0]['model'])->toBe('User');
});
