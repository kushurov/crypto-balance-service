<?php

namespace App\Http\Controllers\Balance;

use App\Http\Controllers\Controller;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetBalanceController extends Controller
{
    public function __invoke(Request $request, CryptoBalanceService $service): JsonResponse
    {
        $request->validate([
            'user_id'  => ['required', 'integer', 'exists:users,id'],
            'currency' => ['required', 'string'],
        ]);

        return response()->json(
            $service->getBalance($request->integer('user_id'), $request->string('currency'))
        );
    }
}
