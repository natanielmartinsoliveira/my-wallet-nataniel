<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;

class DepositMoney
{
    use RecordsLedgerEntries;

    public function execute(Wallet $wallet, string $amount, ?User $initiator = null): Transaction
    {
        return $this->recordTransaction(
            type: Transaction::TYPE_DEPOSIT,
            entries: [
                ['wallet_id' => $wallet->id, 'amount' => $amount],
            ],
            initiatedByUserId: $initiator?->id,
            reversedTransactionId: null,
        );
    }
}
