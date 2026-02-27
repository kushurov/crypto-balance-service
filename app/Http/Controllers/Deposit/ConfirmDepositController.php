<?php

namespace App\Http\Controllers\Deposit;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfirmDepositController extends Controller
{
    public function __invoke(Request $request, Transaction $transaction, CryptoBalanceService $service): JsonResponse
    {
        $request->validate([
            'confirmations' => ['required', 'integer', 'min:0'],
        ]);

        $transaction = $service->confirmDeposit($transaction, $request->integer('confirmations'));

        return response()->json([
            'message'     => 'Подтверждения обновлены',
            'transaction' => $transaction,
        ]);
    }
}
