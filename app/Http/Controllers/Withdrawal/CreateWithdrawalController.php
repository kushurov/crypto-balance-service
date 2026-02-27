<?php

namespace App\Http\Controllers\Withdrawal;

use App\Exceptions\InsufficientBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\WithdrawalRequest;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;

class CreateWithdrawalController extends Controller
{
    public function __invoke(WithdrawalRequest $request, CryptoBalanceService $service): JsonResponse
    {
        try {
            $transaction = $service->createWithdrawal(
                userId:    $request->integer('user_id'),
                currency:  $request->string('currency'),
                amount:    $request->string('amount'),
                address:   $request->string('address'),
                fee:       $request->string('fee', '0'),
            );
        } catch (InsufficientBalanceException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'message'     => 'Запрос на вывод создан',
            'transaction' => $transaction,
        ], 201);
    }
}
