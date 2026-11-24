<?php

// Building the OpenAPI document needs more than PHP's default 128 MB.
ini_set('memory_limit', '512M');

describe('who can open the docs', function (): void {
    it('returns 403 for the page and the OpenAPI file when docs are not switched on', function (string $url): void {
        $this->get($url)->assertForbidden();
    })->with(['the page' => '/docs/api', 'the OpenAPI file' => '/docs/api.json']);

    it('opens both to anyone, with no sign-in, when NAIJAFRESH_DOCS_PUBLIC is on', function (string $url): void {
        config()->set('naijafresh.docs.public', true);

        $this->get($url)->assertOk();
    })->with(['the page' => '/docs/api', 'the OpenAPI file' => '/docs/api.json']);
});

/**
 * The published OpenAPI document, built once for the whole file: generating it is memory
 * heavy, and the queue worker tests that run later in the suite stop at 128 MB.
 *
 * @return array<string, mixed>
 */
function publishedDocument(): array
{
    static $document = null;

    config()->set('naijafresh.docs.public', true);

    return $document ??= test()->getJson('/docs/api.json')->assertOk()->json();
}

describe('the published document', function (): void {
    beforeEach(function (): void {
        $this->document = publishedDocument();
        $this->operations = collect($this->document['paths'])
            ->flatMap(fn (array $path, string $uri): array => collect($path)
                ->only(['get', 'post', 'put', 'patch', 'delete'])
                ->mapWithKeys(fn (array $operation, string $method): array => [strtoupper($method).' '.$uri => $operation])
                ->all());
    });

    it('is titled, versioned and explains money, weights, errors and payments', function (): void {
        expect($this->document['info']['title'])->toBe('NaijaFresh API')
            ->and($this->document['info']['version'])->toBe('1.0.0')
            ->and($this->document['info']['description'])->toContain('kobo', 'grams', '429', 'Paystack');
    });

    it('serves paths below /api/v1 without repeating the prefix', function (): void {
        expect($this->document['servers'][0]['url'])->toEndWith('/api/v1')
            ->and($this->operations->keys())->toContain('POST /auth/login', 'GET /orders', 'GET /admin/products');
    });

    it('gives every endpoint a summary and a group', function (): void {
        $missing = $this->operations->reject(fn (array $operation): bool => filled($operation['summary'] ?? null) && filled($operation['tags'] ?? null));

        expect($missing->keys()->all())->toBe([]);
    });

    it('marks sign-in and the catalogue open, and the rest as needing a bearer token', function (): void {
        $open = $this->operations->filter(fn (array $operation): bool => ($operation['security'] ?? null) === [])->keys();

        expect($open)->toContain('POST /auth/login', 'POST /auth/register', 'GET /products', 'GET /delivery-windows')
            ->and($open)->not->toContain('GET /orders', 'POST /orders', 'GET /admin/products', 'GET /admin/system/overview')
            ->and($this->document['security'][0])->toHaveKey('http')
            ->and($this->document['components']['securitySchemes']['http'])->toMatchArray(['type' => 'http', 'scheme' => 'bearer']);
    });

    it('keeps the Paystack webhook out, because only Paystack calls it', function (): void {
        expect(collect($this->operations->keys())->filter(fn (string $key): bool => str_contains($key, 'webhook'))->all())->toBe([]);
    });

    it('groups super-admin and admin endpoints apart from the customer ones', function (): void {
        expect($this->operations['GET /admin/system/overview']['tags'])->toBe(['System (super admin)'])
            ->and($this->operations['GET /admin/products']['tags'])->toBe(['Admin: Products'])
            ->and($this->operations['GET /products']['tags'])->toBe(['Products']);
    });
});
