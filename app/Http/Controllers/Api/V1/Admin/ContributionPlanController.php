<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ContributionPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContributionPlan\CancelContributionPlanRequest;
use App\Http\Requests\ContributionPlan\RecordRefundRequest;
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
            'refund_due' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $plans = ContributionPlan::query()
            ->with(['installments', 'user:id,name,email', 'order:id,reference', 'product'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('overdue'), fn ($q) => $q
                ->where('status', ContributionPlanStatus::Active->value)
                ->whereHas('installments', fn ($i) => $i->whereNull('paid_at')->whereDate('due_on', '<', today())))
            ->when($request->boolean('refund_due'), fn ($q) => $q
                ->where('status', ContributionPlanStatus::Cancelled->value)
                ->whereRaw('refunded_kobo < (select coalesce(sum(amount_kobo), 0) from contribution_installments where contribution_installments.contribution_plan_id = contribution_plans.id and contribution_installments.paid_at is not null)'))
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
        return new ContributionPlanResource($plan->load(['installments', 'user:id,name,email', 'order:id,reference', 'product']));
    }

    /**
     * Record an installment paid offline (a bank transfer, cash at the office).
     */
    public function recordPayment(Request $request, ContributionPlan $plan, int $number, ContributionService $contributions)
    {
        $installment = $plan->installments()->where('number', $number)->firstOrFail();

        $contributions->recordManualPayment($installment, $request->user());

        return new ContributionPlanResource($plan->refresh()->load(['installments', 'user:id,name,email', 'order:id,reference', 'product']));
    }

    /**
     * Stop a plan on the customer's behalf (for example when the pack can no longer be supplied).
     */
    public function cancel(CancelContributionPlanRequest $request, ContributionPlan $plan, ContributionService $contributions)
    {
        $plan = $contributions->cancel($plan, $request->user(), $request->validated('reason'));

        return new ContributionPlanResource($plan->load(['installments', 'user:id,name,email', 'order:id,reference', 'product']));
    }

    /**
     * Record money sent back to the customer for a cancelled plan.
     */
    public function recordRefund(RecordRefundRequest $request, ContributionPlan $plan, ContributionService $contributions)
    {
        $data = $request->validated();

        $plan = $contributions->recordRefund($plan, $request->user(), $data['amount_kobo'] ?? null, $data['note'] ?? null);

        return new ContributionPlanResource($plan->load(['installments', 'user:id,name,email', 'order:id,reference', 'product']));
    }
}
