<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderIssueStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderIssue\ResolveOrderIssueRequest;
use App\Http\Resources\OrderIssueResource;
use App\Models\OrderIssue;
use App\Services\Orders\OrderIssueService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderIssueController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(OrderIssueStatus::class)]]);

        $issues = OrderIssue::query()
            ->with(['items', 'order.payment'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return OrderIssueResource::collection($issues);
    }

    public function show(OrderIssue $issue)
    {
        return new OrderIssueResource($issue->load(['items', 'photos', 'order.payment']));
    }

    /**
     * Settle a problem report: refunded, replaced or declined.
     */
    public function resolve(ResolveOrderIssueRequest $request, OrderIssue $issue, OrderIssueService $issues)
    {
        $data = $request->validated();

        $issue = $issues->resolve(
            $issue,
            $request->user(),
            OrderIssueStatus::from($data['outcome']),
            isset($data['amount_kobo']) ? (int) $data['amount_kobo'] : null,
            $data['note'] ?? null,
        );

        return new OrderIssueResource($issue->load(['items', 'photos', 'order.payment']));
    }
}
