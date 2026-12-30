<?php

use App\Enums\SoldBy;
use App\Enums\StorageType;
use App\Models\Category;
use App\Models\Product;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ProductSeeder;

it('keeps fresh and frozen proteins together in Protein, each cuttable, and fixed frozen packs elsewhere', function (): void {
    $this->seed(CategorySeeder::class);
    $this->seed(ProductSeeder::class);

    $protein = Product::query()->whereHas('category', fn ($q) => $q->where('slug', 'protein')->orWhereRelation('parent', 'slug', 'protein'))->get();

    expect($protein->where('storage_type', StorageType::Chilled))->not->toBeEmpty()
        ->and($protein->where('storage_type', StorageType::Frozen))->not->toBeEmpty()
        ->and($protein->where('sold_by', SoldBy::Weight)->every(fn (Product $p): bool => $p->canBeCut()))->toBeTrue()
        ->and($protein->firstWhere('name', 'Whole Chicken (Cut)')->isSoldByWeight())->toBeTrue();

    $packs = Product::query()->whereIn('name', ['Frozen Mixed Vegetables (1kg Pack)', 'Frozen Yam Chips (1kg Pack)'])->with('category')->get();

    expect($packs->pluck('category.slug')->sort()->values()->all())->toBe(['staples', 'vegetables'])
        ->and(Category::query()->where('slug', 'frozen-foods')->exists())->toBeFalse();
});

it('lets the storefront filter Protein by fresh or frozen', function (): void {
    $this->seed(CategorySeeder::class);
    $this->seed(ProductSeeder::class);

    $names = fn (string $storage): array => collect($this->getJson("/api/v1/products?category=protein&storage={$storage}&per_page=50")
        ->assertOk()->json('data'))->pluck('name')->all();

    expect($names('chilled'))->toContain('Fresh Beef (Cut & Washed)')->not->toContain('Frozen Chicken Wings')
        ->and($names('frozen'))->toContain('Frozen Chicken Wings')->not->toContain('Fresh Beef (Cut & Washed)');
});

it('brings an existing store in line: frozen weight-sold products move to Protein and every protein can be cut', function (): void {
    $protein = Category::factory()->create(['slug' => 'protein']);
    $frozenFoods = Category::factory()->create(['slug' => 'frozen-foods']);

    $frozenChicken = Product::factory()->for($frozenFoods)->byWeight()->frozen()->create();
    $vegPack = Product::factory()->for($frozenFoods)->frozen()->create();
    $freshBeef = Product::factory()->for($protein)->byWeight()->create(['offers_cutting' => false]);
    $dishItem = Product::factory()->for($protein)->create();

    (require database_path('migrations/2026_12_17_084539_move_frozen_proteins_into_protein_and_offer_cutting.php'))->up();

    expect($frozenChicken->refresh()->category_id)->toBe($protein->id)
        ->and($frozenChicken->canBeCut())->toBeTrue()
        ->and($freshBeef->refresh()->canBeCut())->toBeTrue()
        ->and($vegPack->refresh()->category_id)->toBe($frozenFoods->id)
        ->and($vegPack->offers_cutting)->toBeFalse()
        ->and($dishItem->refresh()->offers_cutting)->toBeFalse();
});

it('tags fresh items as fresh, and never frozen or dried ones', function (): void {
    $this->seed(CategorySeeder::class);
    $this->seed(ProductSeeder::class);

    $tagged = Product::query()->whereJsonContains('tags', 'fresh')->pluck('name');

    expect($tagged)->toContain('Fresh Tomatoes', 'Waterleaf', 'Pineapple', 'Fresh Beef (Cut & Washed)', 'Jollof Rice Kit')
        ->not->toContain('Frozen Goat Meat', 'Frozen Mixed Vegetables (1kg Pack)', 'Dried Stockfish (Panla)', 'Parboiled Rice');
});
