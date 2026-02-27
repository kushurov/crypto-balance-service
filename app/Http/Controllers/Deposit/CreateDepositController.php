<?php

namespace App\Http\Controllers\Deposit;

use App\Http\Controllers\Controller;
use App\Http\Requests\DepositRequest;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;

class CreateDepositController extends Controller
{
    public function __invoke(DepositRequest $request, CryptoBalanceService $service): JsonResponse
    {
        $transaction = $service->createDeposit(
            userId:    $request->integer('user_id'),
            currency:  $request->string('currency'),
            amount:    $request->string('amount'),
            txHash:    $request->string('tx_hash'),
            address:   $request->string('address'),
        );

        return response()->json([
            'message'     => 'Депозит создан, ожидает подтверждений',
            'transaction' => $transaction,
        ], 201);
    }
}
