<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\TransferMoney;
use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_moves_balance_from_sender_to_receiver(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();

        $transaction = (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '30.00', $sender);

        $this->assertSame(Transaction::TYPE_TRANSFER, $transaction->type);
        $this->assertSame('70.00', $sender->wallet->fresh()->balance);
        $this->assertSame('40.00', $receiver->wallet->fresh()->balance);
        $this->assertCount(2, $transaction->entries);
    }

    public function test_it_rejects_transfer_with_insufficient_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $this->expectException(InsufficientBalanceException::class);

        (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '30.00', $sender);

        $this->assertSame('10.00', $sender->wallet->fresh()->balance);
    }

    public function test_it_rejects_transfer_to_own_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();

        $this->expectException(SelfTransferException::class);

        (new TransferMoney())->execute($user->wallet, $user->wallet, '10.00', $user);
    }

    public function test_two_sequential_transfers_cannot_overdraw_the_wallet(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiverA = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $receiverB = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        (new TransferMoney())->execute($sender->wallet, $receiverA->wallet, '40.00', $sender);

        $this->expectException(InsufficientBalanceException::class);

        (new TransferMoney())->execute($sender->wallet->fresh(), $receiverB->wallet, '40.00', $sender);
    }
}
