<?php

namespace App\Services;

use App\Enums\RiskLevel;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CryptoBalanceService
{
    // ---- Настройки рисков -----------------------------------------------

    /** Минимальное кол-во подтверждений по валюте для зачисления */
    private const CONFIRMATIONS_REQUIRED = [
        'BTC'  => 3,
        'ETH'  => 12,
        'USDT' => 12,
    ];

    private const DEFAULT_CONFIRMATIONS = 6;

    /** Суточный лимит вывода (в единицах валюты) */
    private const DAILY_WITHDRAW_LIMITS = [
        'BTC'  => '1',
        'ETH'  => '10',
        'USDT' => '10000',
    ];

    /** Порог суммы для повышенного risk-level */
    private const HIGH_AMOUNT_THRESHOLDS = [
        'BTC'  => '0.5',
        'ETH'  => '5',
        'USDT' => '5000',
    ];

    // =====================================================================
    //  ЗАЧИСЛЕНИЕ (Deposit)
    // =====================================================================

    /**
     * Создать входящую транзакцию (депозит).
     *
     * Вызывается, когда блокчейн-нода обнаруживает входящий перевод.
     * Средства НЕ зачисляются сразу — транзакция получает статус "pending"
     * и ждёт набора подтверждений.
     */
    public function createDeposit(
        int    $userId,
        string $currency,
        string $amount,
        string $txHash,
        string $address,
    ): Transaction {
        $currency = strtoupper($currency);

        return DB::transaction(function () use ($userId, $currency, $amount, $txHash, $address) {
            $wallet = $this->getOrCreateWallet($userId, $currency);

            $riskLevel   = $this->assessDepositRisk($currency, $amount, $txHash);
            $confirmations = self::CONFIRMATIONS_REQUIRED[$currency] ?? self::DEFAULT_CONFIRMATIONS;

            $transaction = Transaction::create([
                'wallet_id'              => $wallet->id,
                'type'                   => TransactionType::Deposit,
                'status'                 => TransactionStatus::Pending,
                'amount'                 => $amount,
                'tx_hash'                => $txHash,
                'address'                => $address,
                'confirmations'          => 0,
                'confirmations_required' => $confirmations,
                'risk_level'             => $riskLevel,
                'risk_comment'           => $riskLevel !== RiskLevel::Low
                    ? 'Требуется дополнительная проверка'
                    : null,
            ]);

            Log::info('Deposit created', [
                'transaction_id' => $transaction->id,
                'wallet_id'      => $wallet->id,
                'amount'         => $amount,
                'currency'       => $currency,
                'risk_level'     => $riskLevel->value,
            ]);

            return $transaction;
        });
    }

    /**
     * Обновить количество подтверждений и при достижении порога — зачислить.
     *
     * Вызывается периодически (через очередь / крон) при получении нового блока.
     */
    public function confirmDeposit(Transaction $transaction, int $confirmations): Transaction
    {
        return DB::transaction(function () use ($transaction, $confirmations) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($transaction->type !== TransactionType::Deposit) {
                throw new \LogicException('Подтверждение доступно только для депозитов');
            }

            if (!in_array($transaction->status, [TransactionStatus::Pending, TransactionStatus::Confirming])) {
                throw new \LogicException("Невозможно подтвердить депозит в статусе {$transaction->status->value}");
            }

            // High-risk транзакции не зачисляются автоматически
            if ($transaction->risk_level === RiskLevel::High) {
                $transaction->update([
                    'confirmations' => $confirmations,
                    'status'        => TransactionStatus::Confirming,
                    'risk_comment'  => 'Ожидает ручной проверки (high risk)',
                ]);
                return $transaction;
            }

            $transaction->update(['confirmations' => $confirmations]);

            if ($confirmations >= $transaction->confirmations_required) {
                $transaction->update(['status' => TransactionStatus::Completed]);

                $wallet = Wallet::lockForUpdate()->findOrFail($transaction->wallet_id);
                $wallet->update([
                    'balance' => bcadd($wallet->balance, $transaction->amount, 18),
                ]);

                Log::info('Deposit confirmed', [
                    'transaction_id' => $transaction->id,
                    'amount'         => $transaction->amount,
                ]);
            } else {
                $transaction->update(['status' => TransactionStatus::Confirming]);
            }

            return $transaction->refresh();
        });
    }

    // =====================================================================
    //  СПИСАНИЕ (Withdrawal)
    // =====================================================================

    /**
     * Создать запрос на вывод средств.
     *
     * 1. Проверяем доступный баланс.
     * 2. Оцениваем риски (суточный лимит, сумма).
     * 3. Замораживаем средства (amount + fee) — «hold».
     * 4. Создаём транзакцию в статусе "pending".
     */
    public function createWithdrawal(
        int    $userId,
        string $currency,
        string $amount,
        string $address,
        string $fee = '0',
    ): Transaction {
        $currency = strtoupper($currency);

        return DB::transaction(function () use ($userId, $currency, $amount, $address, $fee) {
            $wallet = Wallet::lockForUpdate()
                ->where('user_id', $userId)
                ->where('currency', $currency)
                ->firstOrFail();

            $total = bcadd($amount, $fee, 18);

            // Проверка доступного баланса
            if (bccomp($wallet->available_balance, $total, 18) < 0) {
                throw new InsufficientBalanceException();
            }

            // Оценка рисков
            $riskLevel   = $this->assessWithdrawalRisk($wallet, $currency, $amount);
            $riskComment = null;

            if ($riskLevel === RiskLevel::High) {
                $riskComment = 'Вывод заблокирован: превышен суточный лимит или крупная сумма';
            }

            // Замораживаем средства
            $wallet->update([
                'frozen_balance' => bcadd($wallet->frozen_balance, $total, 18),
            ]);

            $transaction = Transaction::create([
                'wallet_id'    => $wallet->id,
                'type'         => TransactionType::Withdrawal,
                'status'       => $riskLevel === RiskLevel::High
                    ? TransactionStatus::Cancelled
                    : TransactionStatus::Pending,
                'amount'       => $amount,
                'fee'          => $fee,
                'address'      => $address,
                'risk_level'   => $riskLevel,
                'risk_comment' => $riskComment,
            ]);

            // Если транзакция сразу отменена из-за высокого риска — размораживаем
            if ($riskLevel === RiskLevel::High) {
                $wallet->update([
                    'frozen_balance' => bcsub($wallet->frozen_balance, $total, 18),
                ]);

                Log::warning('Withdrawal blocked by risk check', [
                    'transaction_id' => $transaction->id,
                    'user_id'        => $userId,
                    'amount'         => $amount,
                ]);
            } else {
                Log::info('Withdrawal created', [
                    'transaction_id' => $transaction->id,
                    'amount'         => $amount,
                    'fee'            => $fee,
                ]);
            }

            return $transaction;
        });
    }

    /**
     * Подтвердить вывод (после отправки в блокчейн).
     *
     * Списываем средства с баланса, снимаем hold, устанавливаем tx_hash.
     */
    public function completeWithdrawal(Transaction $transaction, string $txHash): Transaction
    {
        return DB::transaction(function () use ($transaction, $txHash) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($transaction->type !== TransactionType::Withdrawal) {
                throw new \LogicException('Завершение доступно только для выводов');
            }

            if ($transaction->status !== TransactionStatus::Pending) {
                throw new \LogicException("Невозможно завершить вывод в статусе {$transaction->status->value}");
            }

            $wallet = Wallet::lockForUpdate()->findOrFail($transaction->wallet_id);
            $total  = bcadd($transaction->amount, $transaction->fee, 18);

            // Списание с баланса и снятие заморозки
            $wallet->update([
                'balance'        => bcsub($wallet->balance, $total, 18),
                'frozen_balance' => bcsub($wallet->frozen_balance, $total, 18),
            ]);

            $transaction->update([
                'status'  => TransactionStatus::Completed,
                'tx_hash' => $txHash,
            ]);

            Log::info('Withdrawal completed', [
                'transaction_id' => $transaction->id,
                'tx_hash'        => $txHash,
            ]);

            return $transaction->refresh();
        });
    }

    /**
     * Отменить вывод (ошибка сети, ручная отмена и т.д.).
     *
     * Размораживаем средства, ставим статус failed.
     */
    public function cancelWithdrawal(Transaction $transaction): Transaction
    {
        return DB::transaction(function () use ($transaction) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);

            if ($transaction->type !== TransactionType::Withdrawal) {
                throw new \LogicException('Отмена доступна только для выводов');
            }

            if (!in_array($transaction->status, [TransactionStatus::Pending, TransactionStatus::Confirming])) {
                throw new \LogicException("Невозможно отменить вывод в статусе {$transaction->status->value}");
            }

            $wallet = Wallet::lockForUpdate()->findOrFail($transaction->wallet_id);
            $total  = bcadd($transaction->amount, $transaction->fee, 18);

            $wallet->update([
                'frozen_balance' => bcsub($wallet->frozen_balance, $total, 18),
            ]);

            $transaction->update(['status' => TransactionStatus::Failed]);

            Log::info('Withdrawal cancelled', ['transaction_id' => $transaction->id]);

            return $transaction->refresh();
        });
    }

    // =====================================================================
    //  Списание комиссии
    // =====================================================================

    /**
     * Списать комиссию (внутренняя операция, не уходит в блокчейн).
     */
    public function chargeFee(int $userId, string $currency, string $amount, string $comment = ''): Transaction
    {
        $currency = strtoupper($currency);

        return DB::transaction(function () use ($userId, $currency, $amount, $comment) {
            $wallet = Wallet::lockForUpdate()
                ->where('user_id', $userId)
                ->where('currency', $currency)
                ->firstOrFail();

            if (bccomp($wallet->available_balance, $amount, 18) < 0) {
                throw new InsufficientBalanceException();
            }

            $wallet->update([
                'balance' => bcsub($wallet->balance, $amount, 18),
            ]);

            return Transaction::create([
                'wallet_id'    => $wallet->id,
                'type'         => TransactionType::Fee,
                'status'       => TransactionStatus::Completed,
                'amount'       => $amount,
                'risk_level'   => RiskLevel::Low,
                'risk_comment' => $comment ?: null,
            ]);
        });
    }

    // =====================================================================
    //  Оценка рисков
    // =====================================================================

    /**
     * Оценка риска входящей транзакции.
     */
    private function assessDepositRisk(string $currency, string $amount, string $txHash): RiskLevel
    {
        // Дубликат tx_hash — подозрительно
        if (Transaction::where('tx_hash', $txHash)->exists()) {
            return RiskLevel::High;
        }

        // Крупная сумма
        $threshold = self::HIGH_AMOUNT_THRESHOLDS[$currency] ?? '0';
        if ($threshold && bccomp($amount, $threshold, 18) >= 0) {
            return RiskLevel::Medium;
        }

        return RiskLevel::Low;
    }

    /**
     * Оценка риска вывода.
     */
    private function assessWithdrawalRisk(Wallet $wallet, string $currency, string $amount): RiskLevel
    {
        // Суточный лимит (high — блокировка, проверяем первым)
        $dailyLimit = self::DAILY_WITHDRAW_LIMITS[$currency] ?? null;
        if ($dailyLimit) {
            $todayTotal = Transaction::where('wallet_id', $wallet->id)
                ->where('type', TransactionType::Withdrawal)
                ->whereIn('status', [TransactionStatus::Pending, TransactionStatus::Completed])
                ->where('created_at', '>=', now()->startOfDay())
                ->selectRaw('COALESCE(SUM(amount), 0) as total')
                ->value('total');

            if (bccomp(bcadd($todayTotal, $amount, 18), $dailyLimit, 18) > 0) {
                return RiskLevel::High;
            }
        }

        // Крупная сумма (medium — доп. проверка)
        $threshold = self::HIGH_AMOUNT_THRESHOLDS[$currency] ?? '0';
        if ($threshold && bccomp($amount, $threshold, 18) >= 0) {
            return RiskLevel::Medium;
        }

        return RiskLevel::Low;
    }

    // =====================================================================
    //  Helpers
    // =====================================================================

    public function getOrCreateWallet(int $userId, string $currency): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $userId, 'currency' => strtoupper($currency)],
            ['balance' => '0', 'frozen_balance' => '0'],
        );
    }

    public function getBalance(int $userId, string $currency): array
    {
        $wallet = Wallet::where('user_id', $userId)
            ->where('currency', strtoupper($currency))
            ->first();

        if (!$wallet) {
            return [
                'currency'          => strtoupper($currency),
                'balance'           => '0',
                'frozen_balance'    => '0',
                'available_balance' => '0',
            ];
        }

        return [
            'currency'          => $wallet->currency,
            'balance'           => $wallet->balance,
            'frozen_balance'    => $wallet->frozen_balance,
            'available_balance' => $wallet->available_balance,
        ];
    }
}
