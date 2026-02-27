<?php

use App\Http\Controllers\Balance\GetBalanceController;
use App\Http\Controllers\Deposit\ConfirmDepositController;
use App\Http\Controllers\Deposit\CreateDepositController;
use App\Http\Controllers\Transaction\ListTransactionsController;
use App\Http\Controllers\Withdrawal\CancelWithdrawalController;
use App\Http\Controllers\Withdrawal\CompleteWithdrawalController;
use App\Http\Controllers\Withdrawal\CreateWithdrawalController;
use Illuminate\Support\Facades\Route;

Route::get('/balance',      GetBalanceController::class);
Route::get('/transactions', ListTransactionsController::class);

Route::post('/deposit',                        CreateDepositController::class);
Route::post('/deposit/{transaction}/confirm',  ConfirmDepositController::class);

Route::post('/withdraw',                         CreateWithdrawalController::class);
Route::post('/withdraw/{transaction}/complete',  CompleteWithdrawalController::class);
Route::post('/withdraw/{transaction}/cancel',    CancelWithdrawalController::class);
