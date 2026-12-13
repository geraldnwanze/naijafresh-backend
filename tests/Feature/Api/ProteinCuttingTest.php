<?php

use App\Models\Category;
use App\Models\DeliveryWindow;
use App\Models\Product;
use App\Models\User;
use App\Services\StoreSettings;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    app(StoreSettings::class)->set(StoreSettings::DELIVERY_FEE_KOBO, 200_000);
    $this->category = Category::factory()->create();
});

/**
 * @param  array<string, mixed>  $line
 */
function placeCutOrder(User $user, array $line): TestResponse
{
    $window = DeliveryWindow::factory()->create();

    return test()->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
        'items' => [$line],
        'contact' => ['first_name' => 'A', 'last_name' => 'B', 'phone' => '08000000000', 'email' => 'a@b.com'],
        'delivery' => ['street' => '1 Road', 'area' => 'Yaba', 'city' => 'Lagos'],
        'delivery_window_id' => $window->id,
        'payment_method' => 'cash_on_delivery',
    ]);
}

it('offers cutting with the piece options on a cuttable protein only', function (): void {
    $beef = Product::factory()->for($this->category)->cuttable([6, 10])->create();
    $rice = Product::factory()->for($this->category)->byWeight()->create();

    $this->getJson("/api/v1/products/{$beef->slug}")
        ->assertOk()
        ->assertJsonPath('data.offers_cutting', true)
        ->assertJsonPath('data.cut_piece_options', [6, 10]);

    $this->getJson("/api/v1/products/{$rice->slug}")
        ->assertOk()
        ->assertJsonPath('data.offers_cutting', false)
        ->assertJsonMissingPath('data.cut_piece_options');
});

it('falls back to the default piece options when none are set', function (): void {
    $beef = Product::factory()->cuttable()->for($this->category)->create();

    $this->getJson("/api/v1/products/{$beef->slug}")
        ->assertJsonPath('data.cut_piece_options', Product::DEFAULT_CUT_PIECE_OPTIONS);
});

it('prices a cut line the same as a whole one and echoes the pieces', function (): void {
    $beef = Product::factory()->for($this->category)->cuttable()->create(['price_kobo' => 650_000]);

    $this->postJson('/api/v1/cart/price', ['items' => [['product_id' => $beef->id, 'quantity' => 2000, 'cut_pieces' => 8]]])
        ->assertOk()
        ->assertJsonPath('data.lines.0.cut_pieces', 8)
        ->assertJsonPath('data.lines.0.line_total_kobo', 1_300_000);

    $this->postJson('/api/v1/cart/price', ['items' => [['product_id' => $beef->id, 'quantity' => 2000]]])
        ->assertOk()
        ->assertJsonPath('data.lines.0.cut_pieces', null);
});

it('rejects a piece count that is not one of the options', function (): void {
    $beef = Product::factory()->for($this->category)->cuttable([6, 10])->create();

    $this->postJson('/api/v1/cart/price', ['items' => [['product_id' => $beef->id, 'quantity' => 1000, 'cut_pieces' => 7]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});

it('rejects cutting a product that does not offer it', function (): void {
    $rice = Product::factory()->for($this->category)->byWeight()->create();

    $this->postJson('/api/v1/cart/price', ['items' => [['product_id' => $rice->id, 'quantity' => 1000, 'cut_pieces' => 8]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});

it('snapshots the pieces on the placed order', function (): void {
    $beef = Product::factory()->for($this->category)->cuttable()->create();
    $user = User::factory()->create();

    placeCutOrder($user, ['product_id' => $beef->id, 'quantity' => 1500, 'cut_pieces' => 12])
        ->assertCreated()
        ->assertJsonPath('data.items.0.cut_pieces', 12);

    $this->assertDatabaseHas('order_items', ['product_id' => $beef->id, 'cut_pieces' => 12]);
});

it('lets an admin turn cutting on for a weight-sold product', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/products', [
        'category_id' => $this->category->id,
        'type' => 'ingredient',
        'name' => 'Goat Meat',
        'description' => 'Fresh goat meat.',
        'price_kobo' => 900_000,
        'sold_by' => 'weight',
        'weight_step_grams' => 500,
        'stock_quantity' => 20_000,
        'offers_cutting' => true,
        'cut_piece_options' => [8, 12],
    ])->assertCreated();

    expect($response->json('data.offers_cutting'))->toBeTrue()
        ->and($response->json('data.cut_piece_options'))->toBe([8, 12]);
});

it('refuses cutting on a product sold per unit', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/products', [
        'category_id' => $this->category->id,
        'type' => 'ingredient',
        'name' => 'Ugu',
        'description' => 'Fresh pumpkin leaves.',
        'price_kobo' => 70_000,
        'unit' => 'bunch',
        'stock_quantity' => 25,
        'offers_cutting' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('offers_cutting');
});
