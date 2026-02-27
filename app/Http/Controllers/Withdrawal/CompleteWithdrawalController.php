<?php

namespace App\Http\Controllers\Withdrawal;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompleteWithdrawalController extends Controller
{
    public function __invoke(Request $request, Transaction $transaction, CryptoBalanceService $service): JsonResponse
    {
        $request->validate([
            'tx_hash' => ['required', 'string'],
        ]);

        $transaction = $service->completeWithdrawal($transaction, $request->string('tx_hash'));

        return response()->json([
            'message'     => 'Вывод завершён',
            'transaction' => $transaction,
        ]);
    }
}
