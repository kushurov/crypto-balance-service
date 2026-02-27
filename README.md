# Crypto Balance Service

Сервис учёта крипто-баланса пользователя. PHP 8.2 + Laravel 12.

Зачисление, списание, заморозка средств на время вывода, контроль рисков.

## Установка

```bash
git clone https://github.com/<your-username>/Crypto-Balance-Service.git
cd Crypto-Balance-Service
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

## Как это работает

### Зачисление (deposit)

Средства не падают на баланс сразу. Сначала транзакция попадает в `pending`, потом набирает подтверждения блокчейна (BTC — 3, ETH/USDT — 12). Только после этого сумма зачисляется на кошелёк.

### Списание (withdrawal)

При создании вывода нужная сумма + комиссия замораживается на балансе (hold). Пользователь не может потратить эти деньги повторно. После успешной отправки в сеть — средства списываются окончательно. Если что-то пошло не так — hold снимается, деньги возвращаются.

### Риски

- **Дубликат tx_hash** — депозит блокируется (high risk), чтобы не зачислить одну транзакцию дважды
- **Крупная сумма** — помечается как medium risk для дополнительной проверки
- **Превышение суточного лимита** на вывод — операция отклоняется
- **High-risk депозиты** не зачисляются автоматически, ждут ручного подтверждения

Все операции с балансом идут через `DB::transaction()` + `lockForUpdate()` — двойное зачисление и овердрафт исключены.

## API

| Метод | URL | Что делает |
|-------|-----|------------|
| GET | `/api/balance?user_id=1&currency=BTC` | Баланс кошелька |
| GET | `/api/transactions?user_id=1&currency=BTC` | История операций |
| POST | `/api/deposit` | Создать депозит |
| POST | `/api/deposit/{id}/confirm` | Обновить подтверждения |
| POST | `/api/withdraw` | Запрос на вывод |
| POST | `/api/withdraw/{id}/complete` | Подтвердить вывод (tx ушла в сеть) |
| POST | `/api/withdraw/{id}/cancel` | Отменить вывод |

### Примеры

```bash
# Депозит
curl -X POST /api/deposit \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "currency": "BTC", "amount": "0.05", "tx_hash": "abc123...", "address": "bc1q..."}'

# Подтверждение депозита
curl -X POST /api/deposit/1/confirm \
  -H "Content-Type: application/json" \
  -d '{"confirmations": 3}'

# Вывод
curl -X POST /api/withdraw \
  -H "Content-Type: application/json" \
  -d '{"user_id": 1, "currency": "BTC", "amount": "0.01", "address": "bc1q...", "fee": "0.0001"}'
```

## Структура

Контроллеры однометодные (`__invoke`), разбиты по доменам:

```
Controllers/
├── Balance/GetBalanceController
├── Deposit/CreateDepositController
├── Deposit/ConfirmDepositController
├── Withdrawal/CreateWithdrawalController
├── Withdrawal/CompleteWithdrawalController
├── Withdrawal/CancelWithdrawalController
└── Transaction/ListTransactionsController
```

Бизнес-логика вынесена в `CryptoBalanceService`. Модели: `Wallet` (баланс + frozen), `Transaction` (история). Статусы и типы — через PHP enums.
