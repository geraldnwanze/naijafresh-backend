<?php

namespace App\Policies;

use App\Models\ContributionPlan;
use App\Models\User;

class ContributionPlanPolicy
{
    public function view(User $user, ContributionPlan $plan): bool
    {
        return $user->isAdmin() || $plan->user_id === $user->id;
    }

    /**
     * Paying installments and choosing the delivery are the owner's to do.
     */
    public function manage(User $user, ContributionPlan $plan): bool
    {
        return $plan->user_id === $user->id;
    }
}
