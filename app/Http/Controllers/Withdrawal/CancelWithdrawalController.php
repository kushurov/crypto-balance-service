<?php

namespace App\Http\Controllers\Withdrawal;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;

class CancelWithdrawalController extends Controller
{
    public function __invoke(Transaction $transaction, CryptoBalanceService $service): JsonResponse
    {
        $transaction = $service->cancelWithdrawal($transaction);

        return response()->json([
            'message'     => 'Вывод отменён',
            'transaction' => $transaction,
        ]);
    }
}
