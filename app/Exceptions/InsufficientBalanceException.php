<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientBalanceException extends RuntimeException
{
    public function __construct(string $message = 'Недостаточно средств на балансе')
    {
        parent::__construct($message);
    }
}
