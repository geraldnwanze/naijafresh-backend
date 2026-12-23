<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContributionPlan\CancelContributionPlanRequest;
use App\Http\Requests\ContributionPlan\ChooseDeliveryRequest;
use App\Http\Requests\ContributionPlan\JoinContributionPlanRequest;
use App\Http\Resources\ContributionPlanResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\ContributionPlan;
use App\Models\Product;
use App\Services\Contributions\ContributionService;
use Illuminate\Http\Request;

class ContributionPlanController extends Controller
{
    public function index(Request $request)
    {
        $plans = $request->user()->contributionPlans()
            ->with(['installments', 'order:id,reference', 'product'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return ContributionPlanResource::collection($plans);
    }

    public function show(ContributionPlan $plan)
    {
        $this->authorize('view', $plan);

        return new ContributionPlanResource($plan->load(['installments', 'order:id,reference', 'product']));
    }

    public function store(JoinContributionPlanRequest $request, ContributionService $contributions)
    {
        $data = $request->validated();
        $product = Product::query()->findOrFail($data['product_id']);

        $plan = $contributions->join($request->user(), $product, $data['months']);

        return (new ContributionPlanResource($plan->load(['installments', 'order:id,reference', 'product'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Start paying one installment by card. The customer is sent to the gateway
     * and comes back through POST /payments/verify.
     */
    public function pay(Request $request, ContributionPlan $plan, int $number, ContributionService $contributions)
    {
        $this->authorize('manage', $plan);

        $installment = $plan->installments()->where('number', $number)->firstOrFail();

        try {
            $result = $contributions->startPayment($installment);
        } catch (PaymentGatewayException $e) {
            report($e);

            return response()->json(['message' => $e->customerMessage()], 502);
        }

        return response()->json([
            'payment' => new PaymentResource($result['payment']->refresh()),
            'checkout' => [
                'requires_redirect' => $result['init']['requires_redirect'] ?? false,
                'authorization_url' => $result['init']['authorization_url'] ?? null,
                'is_mock' => $result['init']['is_mock'] ?? false,
                'reference' => $result['payment']->reference,
            ],
        ]);
    }

    /**
     * Stop a plan that has not been ordered. Whatever was paid is refunded by staff.
     */
    public function cancel(CancelContributionPlanRequest $request, ContributionPlan $plan, ContributionService $contributions)
    {
        $this->authorize('manage', $plan);

        $plan = $contributions->cancel($plan, $request->user(), $request->validated('reason'), $request->validated('refund_preference') === 'credit');

        return new ContributionPlanResource($plan->load(['installments', 'order:id,reference', 'product']));
    }

    /**
     * Take the refund owed on a cancelled plan as store credit.
     */
    public function refundAsCredit(ContributionPlan $plan, ContributionService $contributions)
    {
        $this->authorize('manage', $plan);

        return new ContributionPlanResource($contributions->refundAsCredit($plan)->load(['installments', 'order:id,reference', 'product']));
    }

    /**
     * Once the plan is fully paid, choose where and when to have the pack delivered.
     */
    public function order(ChooseDeliveryRequest $request, ContributionPlan $plan, ContributionService $contributions)
    {
        $this->authorize('manage', $plan);

        $order = $contributions->placeOrder($plan, $request->validated());

        return (new OrderResource($order->load(['items', 'delivery', 'payment', 'deliveryWindow'])))
            ->response()
            ->setStatusCode(201);
    }
}
