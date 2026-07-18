<?php

namespace Tests\Feature\Api;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionReversalTest extends TestCase
{
    use RefreshDatabase;

    public function test_sender_can_reverse_a_transfer(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $transferResponse = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);
        $transactionId = $transferResponse->json('transaction_id');

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(201)->assertJson(['balance' => '100.00']);
        $this->assertSame('0.00', $receiver->wallet->fresh()->balance);
    }

    public function test_receiver_can_also_reverse_a_transfer(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $transferResponse = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);
        $transactionId = $transferResponse->json('transaction_id');

        $this->actingAs($receiver, 'sanctum')
            ->postJson("/api/transactions/{$transactionId}/reverse")
            ->assertStatus(201);
    }

    public function test_reversing_twice_returns_409(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $depositResponse = $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);
        $transactionId = $depositResponse->json('transaction_id');

        $this->actingAs($user, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response = $this->actingAs($user, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(409)->assertJson(['error_code' => 'transaction_already_reversed']);
    }

    public function test_a_non_participant_cannot_reverse_returns_403(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $depositResponse = $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);
        $transactionId = $depositResponse->json('transaction_id');

        $response = $this->actingAs($stranger, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(403)->assertJson(['error_code' => 'unauthorized_reversal']);
    }

    public function test_reversal_requires_authentication(): void
    {
        $transaction = Transaction::factory()->create();

        $this->postJson("/api/transactions/{$transaction->id}/reverse")->assertStatus(401);
    }
}
