<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_it_shows_the_balance_and_statement(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '15.00']))->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200)->assertSee('15.00');
    }

    public function test_deposit_form_credits_the_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($user)->post('/dashboard/deposit', ['amount' => '10.00']);

        $response->assertRedirect('/dashboard');
        $this->assertSame('10.00', $user->wallet->fresh()->balance);
    }

    public function test_transfer_form_moves_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($sender)->post('/dashboard/transfer', [
            'to_email' => $receiver->email,
            'amount' => '20.00',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertSame('30.00', $sender->wallet->fresh()->balance);
        $this->assertSame('20.00', $receiver->wallet->fresh()->balance);
    }

    public function test_transfer_form_shows_error_on_insufficient_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '5.00']))->create();
        $receiver = User::factory()->has(Wallet::factory())->create();

        $response = $this->actingAs($sender)->post('/dashboard/transfer', [
            'to_email' => $receiver->email,
            'amount' => '20.00',
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');
        $this->assertSame('5.00', $sender->wallet->fresh()->balance);
    }

    public function test_reverse_form_reverses_a_transaction(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $this->actingAs($user)->post('/dashboard/deposit', ['amount' => '10.00']);
        $transactionId = $user->wallet->fresh()->entries()->first()->transaction_id;

        $response = $this->actingAs($user)->post("/dashboard/transactions/{$transactionId}/reverse");

        $response->assertRedirect('/dashboard');
        $this->assertSame('0.00', $user->wallet->fresh()->balance);
    }
}
