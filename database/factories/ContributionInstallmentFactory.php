<?php

namespace Database\Factories;

use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContributionInstallment>
 */
class ContributionInstallmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contribution_plan_id' => ContributionPlan::factory(),
            'number' => 1,
            'amount_kobo' => 1_000_000,
            'due_on' => today(),
            'paid_at' => null,
        ];
    }
}
