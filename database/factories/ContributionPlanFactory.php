<?php

namespace Database\Factories;

use App\Enums\ContributionPlanStatus;
use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use App\Models\Product;
use App\Models\User;
use App\Support\Reference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContributionPlan>
 */
class ContributionPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => Reference::contributionPlan(),
            'user_id' => User::factory(),
            'product_id' => Product::factory()->foodPack(),
            'product_name' => 'Family Food Pack',
            'product_image_url' => null,
            'months' => 3,
            'pack_price_kobo' => 3_000_000,
            'delivery_fee_kobo' => 0,
            'total_kobo' => 3_000_000,
            'status' => ContributionPlanStatus::Active,
        ];
    }

    /**
     * Creates the monthly installments (equal parts, first due today) after the plan.
     */
    public function withInstallments(int $paid = 0): static
    {
        return $this->afterCreating(function (ContributionPlan $plan) use ($paid): void {
            $each = intdiv($plan->total_kobo, $plan->months);

            for ($number = 1; $number <= $plan->months; $number++) {
                ContributionInstallment::factory()->for($plan, 'plan')->create([
                    'number' => $number,
                    'amount_kobo' => $number === 1 ? $plan->total_kobo - $each * ($plan->months - 1) : $each,
                    'due_on' => today()->addMonthsNoOverflow($number - 1),
                    'paid_at' => $number <= $paid ? now() : null,
                ]);
            }
        });
    }

    public function paidUp(): static
    {
        return $this->state(fn () => ['status' => ContributionPlanStatus::PaidUp, 'completed_at' => now()])
            ->withInstallments(paid: 3);
    }
}
