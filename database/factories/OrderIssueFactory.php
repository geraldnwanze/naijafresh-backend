<?php

namespace Database\Factories;

use App\Enums\OrderIssueReason;
use App\Models\Order;
use App\Models\OrderIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderIssue>
 */
class OrderIssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'user_id' => fn (array $attributes) => Order::query()->findOrFail($attributes['order_id'])->user_id,
            'reason' => OrderIssueReason::Spoiled,
            'description' => fake()->sentence(),
        ];
    }
}
