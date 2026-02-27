<?php

namespace App\Models;

use App\Enums\RiskLevel;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    protected $fillable = [
        'wallet_id',
        'type',
        'status',
        'amount',
        'fee',
        'tx_hash',
        'confirmations',
        'confirmations_required',
        'address',
        'risk_level',
        'risk_comment',
    ];

    protected function casts(): array
    {
        return [
            'type'       => TransactionType::class,
            'status'     => TransactionStatus::class,
            'risk_level' => RiskLevel::class,
            'amount'     => 'decimal:18',
            'fee'        => 'decimal:18',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
