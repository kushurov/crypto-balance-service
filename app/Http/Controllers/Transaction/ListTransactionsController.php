<?php

namespace App\Http\Controllers\Transaction;

use App\Http\Controllers\Controller;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListTransactionsController extends Controller
{
    public function __invoke(Request $request, CryptoBalanceService $service): JsonResponse
    {
        $request->validate([
            'user_id'  => ['required', 'integer', 'exists:users,id'],
            'currency' => ['required', 'string'],
        ]);

        $wallet = $service->getOrCreateWallet(
            $request->integer('user_id'),
            $request->string('currency'),
        );

        $transactions = $wallet->transactions()
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json($transactions);
    }
}
