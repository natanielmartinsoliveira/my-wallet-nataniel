<?php

namespace App\Domain\Wallet\Support;

use App\Models\Transaction;
use App\Models\TransactionEntry;
use App\Models\Wallet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

trait RecordsLedgerEntries
{
    /**
     * @param  array<int, array{wallet_id: int, amount: string}>  $entries
     * @param  (callable(Collection<int, Wallet>): void)|null  $beforeApply
     */
    protected function recordTransaction(
        string $type,
        array $entries,
        ?int $initiatedByUserId,
        ?int $reversedTransactionId,
        ?callable $beforeApply = null,
    ): Transaction {
        return DB::transaction(function () use ($type, $entries, $initiatedByUserId, $reversedTransactionId, $beforeApply) {
            $walletIds = collect($entries)->pluck('wallet_id')->unique()->sort()->values();

            $wallets = Wallet::whereIn('id', $walletIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($beforeApply !== null) {
                $beforeApply($wallets);
            }

            $transaction = Transaction::create([
                'type' => $type,
                'status' => Transaction::STATUS_COMPLETED,
                'initiated_by_user_id' => $initiatedByUserId,
                'reversed_transaction_id' => $reversedTransactionId,
            ]);

            foreach ($entries as $entry) {
                TransactionEntry::create([
                    'transaction_id' => $transaction->id,
                    'wallet_id' => $entry['wallet_id'],
                    'amount' => $entry['amount'],
                ]);

                $wallet = $wallets[$entry['wallet_id']];
                $wallet->balance = bcadd((string) $wallet->balance, $entry['amount'], 2);
                $wallet->save();
            }

            return $transaction->fresh('entries');
        });
    }
}
