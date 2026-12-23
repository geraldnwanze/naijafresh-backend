<?php

namespace App\Services\Orders;

use App\Enums\ActivityEvent;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockLevel;
use App\Exceptions\CartException;
use App\Models\ContributionPlan;
use App\Models\DeliveryWindow;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Cart\CartPricingService;
use App\Services\Credit\StoreCreditService;
use App\Services\Notifications\OrderNotifier;
use App\Services\Notifications\StockNotifier;
use App\Support\Analytics;
use App\Support\Reference;
use Illuminate\Support\Facades\DB;

/**
 * Creates orders from a validated checkout payload. All money is recalculated
 * from the database here — the client only supplies product ids and quantities.
 */
class OrderService
{
    public function __construct(
        private readonly CartPricingService $pricing,
        private readonly Analytics $analytics,
        private readonly OrderNotifier $notifier,
        private readonly StockNotifier $stockNotifier,
        private readonly ActivityLogger $activity,
        private readonly StoreCreditService $credit,
    ) {}

    /**
     * @param  array{
     *     contact: array{first_name: string, last_name: string, phone: string, email: string},
     *     delivery: array{street: string, area: string, city: string, state?: string|null, country?: string|null, notes?: string|null},
     *     delivery_window_id: int,
     *     delivery_date?: string|null,
     *     payment_method: string,
     *     use_store_credit?: bool|null,
     *     items: list<array{product_id: int, variant_id?: int|null, quantity: int}>
     * }  $data
     */
    public function place(User $user, array $data): Order
    {
        $priced = $this->pricing->price($data['items']);
        $window = DeliveryWindow::query()->active()->findOrFail($data['delivery_window_id']);
        $paymentMethod = PaymentMethod::from($data['payment_method']);

        return DB::transaction(function () use ($user, $data, $priced, $window, $paymentMethod): Order {
            $stockCrossings = $this->assertStockAndDecrement($priced['lines']);

            $delivery = $data['delivery'];

            $order = new Order([
                'reference' => Reference::order(),
                'status' => OrderStatus::Pending,
                'contact_first_name' => $data['contact']['first_name'],
                'contact_last_name' => $data['contact']['last_name'],
                'contact_phone' => $data['contact']['phone'],
                'contact_email' => $data['contact']['email'],
                'delivery_street' => $delivery['street'],
                'delivery_area' => $delivery['area'],
                'delivery_city' => $delivery['city'],
                'delivery_state' => $delivery['state'] ?? null,
                'delivery_country' => $delivery['country'] ?? config('naijafresh.store.default_country'),
                'delivery_notes' => $delivery['notes'] ?? null,
                'delivery_window_id' => $window->id,
                'delivery_window_label' => $window->label,
                'delivery_window_time' => $window->displayTime(),
                'delivery_date' => $data['delivery_date'] ?? null,
                'payment_method' => $paymentMethod,
                'currency' => $priced['currency'],
                'subtotal_kobo' => $priced['subtotal_kobo'],
                'delivery_fee_kobo' => $priced['delivery_fee_kobo'],
                'discount_kobo' => $priced['discount_kobo'],
                'total_kobo' => $priced['total_kobo'],
                'placed_at' => now(),
            ]);

            $order->user()->associate($user);
            $order->save();

            if ($data['use_store_credit'] ?? false) {
                $order->update(['store_credit_kobo' => $this->credit->spendOnOrder($user, $order, $order->total_kobo)]);
            }

            $this->createItems($order, $priced['lines']);

            $this->createDelivery($order, $priced['delivery_fee_kobo'], $window, $data['delivery_date'] ?? null);

            $this->analytics->track('order_placed', [
                'order_reference' => $order->reference,
                'total_kobo' => $order->total_kobo,
                'item_count' => $priced['item_count'],
                'payment_method' => $paymentMethod->value,
            ]);

            $this->activity->log(ActivityEvent::OrderPlaced, "Order {$order->reference} placed", $order, [
                'total_kobo' => $order->total_kobo,
                'payment_method' => $paymentMethod->value,
            ], $user);

            $this->notifier->orderPlaced($order);
            $this->stockNotifier->lowStock($stockCrossings, $order);

            return $order->load(['items', 'delivery', 'deliveryWindow']);
        });
    }

    /**
     * Places the order for a fully paid savings plan. The customer has already
     * paid in installments, so the order starts Confirmed with a settled payment
     * and the pack is taken out of stock now, at handover.
     *
     * @param  array{
     *     contact: array{first_name: string, last_name: string, phone: string, email: string},
     *     delivery: array{street: string, area: string, city: string, state?: string|null, country?: string|null, notes?: string|null},
     *     delivery_window_id: int,
     *     delivery_date?: string|null
     * }  $data
     */
    public function placeForContribution(ContributionPlan $plan, array $data): Order
    {
        $product = $plan->product;

        if ($product === null) {
            throw CartException::unavailable($plan->product_name);
        }

        $window = DeliveryWindow::query()->active()->findOrFail($data['delivery_window_id']);

        return DB::transaction(function () use ($plan, $product, $data, $window): Order {
            $lines = [[
                'product' => $product,
                'variant' => null,
                'cut_pieces' => null,
                'quantity' => 1,
                'unit_price_kobo' => $plan->pack_price_kobo,
                'line_total_kobo' => $plan->pack_price_kobo,
                'unit_cost_kobo' => $product->cost_price_kobo,
                'line_cost_kobo' => $product->cost_price_kobo,
            ]];

            $stockCrossings = $this->assertStockAndDecrement($lines);

            $delivery = $data['delivery'];

            $order = new Order([
                'reference' => Reference::order(),
                'status' => OrderStatus::Confirmed,
                'contact_first_name' => $data['contact']['first_name'],
                'contact_last_name' => $data['contact']['last_name'],
                'contact_phone' => $data['contact']['phone'],
                'contact_email' => $data['contact']['email'],
                'delivery_street' => $delivery['street'],
                'delivery_area' => $delivery['area'],
                'delivery_city' => $delivery['city'],
                'delivery_state' => $delivery['state'] ?? null,
                'delivery_country' => $delivery['country'] ?? config('naijafresh.store.default_country'),
                'delivery_notes' => $delivery['notes'] ?? null,
                'delivery_window_id' => $window->id,
                'delivery_window_label' => $window->label,
                'delivery_window_time' => $window->displayTime(),
                'delivery_date' => $data['delivery_date'] ?? null,
                'payment_method' => PaymentMethod::Paystack,
                'currency' => config('naijafresh.currency'),
                'subtotal_kobo' => $plan->pack_price_kobo,
                'delivery_fee_kobo' => $plan->delivery_fee_kobo,
                'discount_kobo' => 0,
                'total_kobo' => $plan->total_kobo,
                'placed_at' => now(),
            ]);

            $order->user()->associate($plan->user);
            $order->save();

            $this->createItems($order, $lines);
            $this->createDelivery($order, $plan->delivery_fee_kobo, $window, $data['delivery_date'] ?? null);

            $order->payment()->create([
                'provider' => 'installments',
                'method' => PaymentMethod::Paystack,
                'status' => PaymentStatus::Paid,
                'currency' => $order->currency,
                'amount_kobo' => $order->total_kobo,
                'reference' => Reference::payment(),
                'paid_at' => now(),
                'meta' => ['contribution_plan' => $plan->reference],
            ]);

            $this->activity->log(ActivityEvent::ContributionOrdered, "Order {$order->reference} placed from savings plan {$plan->reference}", $order, [
                'total_kobo' => $order->total_kobo,
                'plan_reference' => $plan->reference,
            ], $plan->user);

            $this->notifier->orderPlaced($order);
            $this->stockNotifier->lowStock($stockCrossings, $order);

            return $order->load(['items', 'delivery', 'deliveryWindow']);
        });
    }

    /**
     * Snapshots each priced line onto the order, so history survives later repricing.
     *
     * @param  list<array{product: Product, variant: mixed, cut_pieces: int|null, quantity: int, unit_price_kobo: int, line_total_kobo: int, unit_cost_kobo: int|null, line_cost_kobo: int|null}>  $lines
     */
    private function createItems(Order $order, array $lines): void
    {
        foreach ($lines as $line) {
            /** @var Product $product */
            $product = $line['product'];

            $order->items()->create([
                'product_id' => $product->id,
                'product_variant_id' => $line['variant']?->id,
                'name' => $product->name,
                'type' => $product->type,
                'sold_by' => $product->sold_by,
                'storage_type' => $product->storage_type,
                'unit' => $product->unit,
                'variant_name' => $line['variant']?->name,
                'cut_pieces' => $line['cut_pieces'],
                'image_url' => $product->image_url,
                'unit_price_kobo' => $line['unit_price_kobo'],
                'quantity' => $line['quantity'],
                'line_total_kobo' => $line['line_total_kobo'],
                'unit_cost_kobo' => $line['unit_cost_kobo'],
                'line_cost_kobo' => $line['line_cost_kobo'],
            ]);
        }
    }

    private function createDelivery(Order $order, int $feeKobo, DeliveryWindow $window, ?string $scheduledDate): void
    {
        $order->delivery()->create([
            'status' => DeliveryStatus::Pending,
            'fee_kobo' => $feeKobo,
            'window_label' => $window->label,
            'window_time' => $window->displayTime(),
            'scheduled_date' => $scheduledDate,
        ]);
    }

    /**
     * Checks and takes stock for every line. Returns the products this sale
     * pushed to a worse stock level (ok → low, low → out…), so admins are
     * alerted once per crossing rather than on every sale of a low product.
     *
     * @param  list<array{product: Product, variant: mixed, cut_pieces: int|null, quantity: int, unit_price_kobo: int, line_total_kobo: int, unit_cost_kobo: int|null, line_cost_kobo: int|null}>  $lines
     * @return list<array{product_id: int, name: string, level: string, stock_label: string}>
     */
    private function assertStockAndDecrement(array $lines): array
    {
        $crossings = [];

        foreach ($lines as $line) {
            /** @var Product $snapshot */
            $snapshot = $line['product'];

            /** @var Product|null $product */
            $product = Product::query()->whereKey($snapshot->id)->lockForUpdate()->first();

            if ($product === null || ! $product->is_available) {
                throw CartException::unavailable($snapshot->name);
            }

            if ($product->stock_quantity < $line['quantity']) {
                throw CartException::insufficientStock($product, $product->stock_quantity);
            }

            $levelBefore = $product->stockLevelFor($product->stock_quantity);

            $product->decrement('stock_quantity', $line['quantity']);

            if ($product->stock_quantity <= 0) {
                $product->forceFill(['is_available' => false])->save();
            }

            $levelAfter = $product->stockLevelFor($product->stock_quantity);

            if ($levelAfter->isWorseThan($levelBefore)) {
                $crossings[$product->id] = [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'level' => $levelAfter->value,
                    'stock_label' => $levelAfter === StockLevel::Out ? 'Out of stock' : $product->quantityLabel($product->stock_quantity).' left',
                ];
            }
        }

        return array_values($crossings);
    }
}
