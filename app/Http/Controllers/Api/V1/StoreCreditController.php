<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StoreCreditEntryResource;
use App\Models\StoreCreditEntry;
use App\Services\Credit\StoreCreditService;
use App\Support\Money;
use Illuminate\Http\Request;

class StoreCreditController extends Controller
{
    /**
     * The signed-in customer's store credit balance and recent history.
     */
    public function show(Request $request, StoreCreditService $credit)
    {
        $balance = $credit->balanceKobo($request->user());

        return response()->json([
            'balance_kobo' => $balance,
            'balance' => Money::format($balance),
            'entries' => StoreCreditEntryResource::collection(
                StoreCreditEntry::query()->where('user_id', $request->user()->id)->latest()->orderByDesc('id')->limit(50)->get()
            ),
        ]);
    }
}
