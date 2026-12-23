<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderIssue\StoreOrderIssueRequest;
use App\Http\Resources\OrderIssueResource;
use App\Models\Order;
use App\Services\Orders\OrderIssueService;

class OrderIssueController extends Controller
{
    /**
     * Report bad, damaged, missing or wrong items on a delivered order.
     */
    public function store(StoreOrderIssueRequest $request, Order $order, OrderIssueService $issues)
    {
        $this->authorize('report', $order);

        $issue = $issues->report($order, $request->user(), $request->validated());

        return (new OrderIssueResource($issue->load('items')))->response()->setStatusCode(201);
    }
}
