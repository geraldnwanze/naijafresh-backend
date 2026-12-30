<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\User;

beforeEach(function (): void {
    $this->protein = Category::factory()->create(['slug' => 'protein']);
    $this->frozen = Category::factory()->childOf($this->protein)->create(['slug' => 'frozen-protein']);
});

describe('shopping', function (): void {
    it('lists top-level categories with their subcategories, counted together', function (): void {
        Product::factory()->for($this->protein)->create();
        Product::factory()->for($this->frozen)->count(2)->create();

        $this->getJson('/api/v1/categories')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.products_count', 3)
            ->assertJsonPath('data.0.children.0.slug', 'frozen-protein')
            ->assertJsonPath('data.0.children.0.products_count', 2);
    });

    it('shows a parent everything below it, and a subcategory only its own', function (): void {
        Product::factory()->for($this->protein)->create();
        Product::factory()->for($this->frozen)->create(['slug' => 'frozen-fish']);
        Product::factory()->for(Category::factory())->create();

        $this->getJson('/api/v1/products?category=protein')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/products?category=frozen-protein')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category.parent.slug', 'protein');
    });

    it('hides subcategories of a hidden category', function (): void {
        $this->protein->update(['is_active' => false]);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/categories/frozen-protein')->assertNotFound();
    });
});

describe('managing', function (): void {
    beforeEach(function (): void {
        $this->actingAs(User::factory()->admin()->create(), 'sanctum');
    });

    it('creates a subcategory', function (): void {
        $this->postJson('/api/v1/admin/categories', ['name' => 'Fresh protein', 'parent_id' => $this->protein->id])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $this->protein->id);
    });

    it('keeps the tree one level deep', function (Closure $attempt): void {
        [$category, $parentId] = $attempt($this);

        $this->putJson("/api/v1/admin/categories/{$category->id}", ['name' => $category->name, 'parent_id' => $parentId])
            ->assertJsonValidationErrors('parent_id');
    })->with([
        'under a subcategory' => [fn ($test) => [Category::factory()->create(), $test->frozen->id]],
        'under itself' => [fn ($test) => [$test->protein, $test->protein->id]],
        'a parent becoming a child' => [fn ($test) => [$test->protein, Category::factory()->create()->id]],
    ]);

    it('will not delete a category that still has subcategories', function (): void {
        $this->deleteJson("/api/v1/admin/categories/{$this->protein->id}")->assertUnprocessable();

        $this->assertModelExists($this->protein);
    });
});
