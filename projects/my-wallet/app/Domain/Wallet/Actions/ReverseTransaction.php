<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReverseTransaction
{
    use RecordsLedgerEntries;

    public function execute(Transaction $transaction, User $requester): Transaction
    {
        if ($transaction->type === Transaction::TYPE_REVERSAL) {
            throw new NonReversibleTransactionException('Um estorno não pode ser estornado.');
        }

        if (! $transaction->involvesUser($requester->id)) {
            throw new UnauthorizedReversalException('Você não participa desta transação.');
        }

        return DB::transaction(function () use ($transaction, $requester) {
            // Re-read and lock the transaction row inside the DB transaction rather than
            // trusting the route-model-bound $transaction instance's in-memory status.
            // Two concurrent reversal requests can both pass the type/participant guards
            // above (which don't depend on concurrent mutation of `status`) with a
            // pre-lock copy that still shows STATUS_COMPLETED; only a fresh, locked read
            // here can correctly detect that the other request already reversed it.
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Transaction::STATUS_REVERSED) {
                throw new TransactionAlreadyReversedException('Esta transação já foi estornada.');
            }

            $reversal = $this->recordTransaction(
                type: Transaction::TYPE_REVERSAL,
                entries: $transaction->entries->map(fn ($entry) => [
                    'wallet_id' => $entry->wallet_id,
                    'amount' => bcmul((string) $entry->amount, '-1', 2),
                ])->all(),
                initiatedByUserId: $requester->id,
                reversedTransactionId: $transaction->id,
            );

            $locked->update(['status' => Transaction::STATUS_REVERSED]);

            return $reversal;
        });
    }
}
