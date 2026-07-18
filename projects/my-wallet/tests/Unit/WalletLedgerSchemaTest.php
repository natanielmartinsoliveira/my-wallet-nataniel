<?php

namespace Tests\Unit;

use App\Models\Transaction;
use App\Models\TransactionEntry;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletLedgerSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_a_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory())->create();

        $this->assertInstanceOf(Wallet::class, $user->wallet);
        $this->assertSame($user->id, $user->wallet->user_id);
    }

    public function test_transaction_entries_belong_to_transaction_and_wallet(): void
    {
        $wallet = Wallet::factory()->create();
        $transaction = Transaction::factory()->create();

        $entry = TransactionEntry::create([
            'transaction_id' => $transaction->id,
            'wallet_id' => $wallet->id,
            'amount' => '10.00',
        ]);

        $this->assertTrue($transaction->entries->contains($entry));
        $this->assertTrue($wallet->entries->contains($entry));
        $this->assertSame('10.00', $entry->amount);
    }

    public function test_transaction_involves_user_checks_entry_wallets(): void
    {
        $owner = User::factory()->has(Wallet::factory())->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $transaction = Transaction::factory()->create();

        TransactionEntry::create([
            'transaction_id' => $transaction->id,
            'wallet_id' => $owner->wallet->id,
            'amount' => '5.00',
        ]);

        $this->assertTrue($transaction->involvesUser($owner->id));
        $this->assertFalse($transaction->involvesUser($stranger->id));
    }
}
