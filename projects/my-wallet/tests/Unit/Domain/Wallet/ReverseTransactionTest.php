<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Domain\Wallet\Actions\ReverseTransaction;
use App\Domain\Wallet\Actions\TransferMoney;
use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReverseTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reverses_a_deposit_and_pulls_the_balance_back(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');

        $reversal = (new ReverseTransaction())->execute($deposit, $user);

        $this->assertSame(Transaction::TYPE_REVERSAL, $reversal->type);
        $this->assertSame('0.00', $user->wallet->fresh()->balance);
        $this->assertSame(Transaction::STATUS_REVERSED, $deposit->fresh()->status);
    }

    public function test_it_reverses_a_transfer_and_can_leave_the_receiver_negative(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $transfer = (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '50.00', $sender);

        // Receiver already spent part of it before the reversal is requested.
        (new TransferMoney())->execute($receiver->wallet->fresh(), $sender->wallet->fresh(), '30.00', $receiver);

        $reversal = (new ReverseTransaction())->execute($transfer, $sender);

        $this->assertSame(Transaction::TYPE_REVERSAL, $reversal->type);
        $this->assertSame('80.00', $sender->wallet->fresh()->balance);
        $this->assertSame('-30.00', $receiver->wallet->fresh()->balance);
    }

    public function test_it_rejects_reversing_the_same_transaction_twice(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');
        (new ReverseTransaction())->execute($deposit, $user);

        $this->expectException(TransactionAlreadyReversedException::class);

        (new ReverseTransaction())->execute($deposit->fresh(), $user);
    }

    public function test_it_rejects_a_racing_second_reversal_that_already_passed_the_pre_lock_status_check(): void
    {
        // Simulates two concurrent reversal requests: both fetch the transaction
        // (and both see status === completed) before either one enters the locked
        // DB::transaction(). The first call reverses successfully; the second call
        // reuses its own stale-but-pre-fetched Transaction instance, so it must be
        // the fresh, lockForUpdate()'d read inside execute() — not the in-memory
        // status of the instance passed in — that catches the double reversal.
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');

        $requestA = Transaction::find($deposit->id);
        $requestB = Transaction::find($deposit->id);

        $this->assertSame(Transaction::STATUS_COMPLETED, $requestA->status);
        $this->assertSame(Transaction::STATUS_COMPLETED, $requestB->status);

        (new ReverseTransaction())->execute($requestA, $user);

        $this->expectException(TransactionAlreadyReversedException::class);

        (new ReverseTransaction())->execute($requestB, $user);
    }

    public function test_it_rejects_reversal_by_a_non_participant(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');

        $this->expectException(UnauthorizedReversalException::class);

        (new ReverseTransaction())->execute($deposit, $stranger);
    }

    public function test_it_rejects_reversing_a_reversal(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');
        $reversal = (new ReverseTransaction())->execute($deposit, $user);

        $this->expectException(NonReversibleTransactionException::class);

        (new ReverseTransaction())->execute($reversal, $user);
    }
}
