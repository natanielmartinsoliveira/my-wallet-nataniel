<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Collection;

class TransferMoney
{
    use RecordsLedgerEntries;

    public function execute(Wallet $from, Wallet $to, string $amount, User $initiator): Transaction
    {
        if ($from->id === $to->id) {
            throw new SelfTransferException('Não é possível transferir para a própria carteira.');
        }

        return $this->recordTransaction(
            type: Transaction::TYPE_TRANSFER,
            entries: [
                ['wallet_id' => $from->id, 'amount' => bcmul($amount, '-1', 2)],
                ['wallet_id' => $to->id, 'amount' => $amount],
            ],
            initiatedByUserId: $initiator->id,
            reversedTransactionId: null,
            beforeApply: function (Collection $wallets) use ($from, $amount) {
                if (bccomp((string) $wallets[$from->id]->balance, $amount, 2) < 0) {
                    throw new InsufficientBalanceException('Saldo insuficiente para realizar a transferência.');
                }
            },
        );
    }
}
