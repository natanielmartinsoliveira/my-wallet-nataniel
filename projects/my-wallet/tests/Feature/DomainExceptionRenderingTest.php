<?php

namespace Tests\Feature;

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DomainExceptionRenderingTest extends TestCase
{
    public function test_insufficient_balance_renders_as_422(): void
    {
        Route::get('/__test/insufficient-balance', function () {
            throw new InsufficientBalanceException('Saldo insuficiente.');
        });

        $response = $this->getJson('/__test/insufficient-balance');

        $response->assertStatus(422)
            ->assertJson(['message' => 'Saldo insuficiente.', 'error_code' => 'insufficient_balance']);
    }

    public function test_transaction_already_reversed_renders_as_409(): void
    {
        Route::get('/__test/already-reversed', function () {
            throw new TransactionAlreadyReversedException('Já estornada.');
        });

        $response = $this->getJson('/__test/already-reversed');

        $response->assertStatus(409)
            ->assertJson(['message' => 'Já estornada.', 'error_code' => 'transaction_already_reversed']);
    }

    public function test_unauthorized_reversal_renders_as_403(): void
    {
        Route::get('/__test/unauthorized-reversal', function () {
            throw new UnauthorizedReversalException('Sem permissão.');
        });

        $response = $this->getJson('/__test/unauthorized-reversal');

        $response->assertStatus(403)
            ->assertJson(['message' => 'Sem permissão.', 'error_code' => 'unauthorized_reversal']);
    }
}
