<?php

use App\Models\Product;

it('pages through products that tie on the sort without repeating or skipping any', function (string $sort): void {
    Product::factory()->count(7)->create(['name' => 'Same', 'price_kobo' => 100_000]);

    $ids = collect([1, 2, 3])->flatMap(fn (int $page): array => $this
        ->getJson("/api/v1/products?sort={$sort}&per_page=3&page={$page}")
        ->assertOk()->json('data.*.id'));

    expect($ids->all())->toBe(Product::query()->orderByDesc('id')->pluck('id')->all());
})->with(['price_asc', 'price_desc', 'name']);
