<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustStoreCreditRequest;
use App\Http\Resources\StoreCreditEntryResource;
use App\Models\StoreCreditEntry;
use App\Models\User;
use App\Services\Credit\StoreCreditService;
use App\Support\Money;

class StoreCreditController extends Controller
{
    /**
     * What the shop owes in store credit, with recent movements.
     */
    public function index()
    {
        $outstanding = (int) StoreCreditEntry::query()->sum('amount_kobo');

        return StoreCreditEntryResource::collection(
            StoreCreditEntry::query()->with('user:id,name,email')->latest()->orderByDesc('id')->paginate(30)
        )->additional(['outstanding_kobo' => $outstanding, 'outstanding' => Money::format($outstanding)]);
    }

    /**
     * Give a customer goodwill credit, or take some back to correct a mistake.
     */
    public function store(AdjustStoreCreditRequest $request, StoreCreditService $credit)
    {
        $customer = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($request->validated('email'))])->firstOrFail();

        $entry = $credit->adjust($customer, $request->user(), (int) $request->validated('amount_kobo'), $request->validated('note'));

        return (new StoreCreditEntryResource($entry->load('user')))->response()->setStatusCode(201);
    }
}
