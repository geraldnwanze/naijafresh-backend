<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ContributionPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContributionPlanResource;
use App\Models\ContributionPlan;
use App\Services\Contributions\ContributionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContributionPlanController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ContributionPlanStatus::class)],
            'overdue' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $plans = ContributionPlan::query()
            ->with(['installments', 'user:id,name,email', 'order:id,reference'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('overdue'), fn ($q) => $q
                ->where('status', ContributionPlanStatus::Active->value)
                ->whereHas('installments', fn ($i) => $i->whereNull('paid_at')->whereDate('due_on', '<', today())))
            ->when($filters['search'] ?? null, function ($q, string $term): void {
                $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $term)).'%';

                $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(reference) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(product_name) LIKE ?', [$like])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like])));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return ContributionPlanResource::collection($plans);
    }

    public function show(ContributionPlan $plan)
    {
        return new ContributionPlanResource($plan->load(['installments', 'user:id,name,email', 'order:id,reference', 'product:id,slug']));
    }

    /**
     * Record an installment paid offline (a bank transfer, cash at the office).
     */
    public function recordPayment(Request $request, ContributionPlan $plan, int $number, ContributionService $contributions)
    {
        $installment = $plan->installments()->where('number', $number)->firstOrFail();

        $contributions->recordManualPayment($installment, $request->user());

        return new ContributionPlanResource($plan->refresh()->load(['installments', 'user:id,name,email', 'order:id,reference']));
    }
}
