<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/wallet')->assertStatus(401);
    }

    public function test_it_returns_the_authenticated_users_balance(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '42.00']))->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/wallet')
            ->assertStatus(200)
            ->assertJson(['balance' => '42.00']);
    }

    public function test_deposit_credits_the_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/wallet/deposit', ['amount' => '25.00']);

        $response->assertStatus(201)->assertJson(['balance' => '25.00']);
        $this->assertSame('25.00', $user->wallet->fresh()->balance);
    }

    public function test_deposit_rejects_non_positive_amount(): void
    {
        $user = User::factory()->has(Wallet::factory())->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/wallet/deposit', ['amount' => '0'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    public function test_transfer_moves_balance_to_the_recipient(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);

        $response->assertStatus(201)->assertJson(['balance' => '60.00']);
        $this->assertSame('40.00', $receiver->wallet->fresh()->balance);
    }

    public function test_transfer_with_insufficient_balance_returns_422_with_error_code(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();
        $receiver = User::factory()->has(Wallet::factory())->create();

        $this->actingAs($sender, 'sanctum')
            ->postJson('/api/wallet/transfer', ['to_email' => $receiver->email, 'amount' => '40.00'])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'insufficient_balance']);
    }

    public function test_transfer_to_unknown_email_fails_validation(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();

        $this->actingAs($sender, 'sanctum')
            ->postJson('/api/wallet/transfer', ['to_email' => 'nobody@example.com', 'amount' => '5.00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('to_email');
    }

    public function test_transactions_endpoint_lists_the_users_ledger_entries(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/wallet/transactions');

        $response->assertStatus(200)->assertJsonCount(1, 'data');
    }
}
