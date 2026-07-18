<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_credits_the_wallet_and_records_a_deposit_transaction(): void
    {
        $wallet = Wallet::factory()->create(['balance' => '10.00']);

        $transaction = (new DepositMoney())->execute($wallet, '5.50');

        $this->assertSame(Transaction::TYPE_DEPOSIT, $transaction->type);
        $this->assertSame('15.50', $wallet->fresh()->balance);
        $this->assertCount(1, $transaction->entries);
        $this->assertSame('5.50', $transaction->entries->first()->amount);
    }

    public function test_it_credits_a_negative_balance_wallet_without_restriction(): void
    {
        $wallet = Wallet::factory()->create(['balance' => '-20.00']);

        (new DepositMoney())->execute($wallet, '5.00');

        $this->assertSame('-15.00', $wallet->fresh()->balance);
    }
}
