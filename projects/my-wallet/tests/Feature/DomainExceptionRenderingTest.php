<?php

namespace Tests\Feature;

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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

    /**
     * AccessDeniedHttpException is what Laravel actually delivers to render() callbacks for
     * every $this->authorize() policy denial (TransactionPolicy::reverse, WalletPolicy::operate,
     * ...), not just transaction reversals. This test hits the render mapping directly, the same
     * way the tests above do, rather than through a specific policy/controller, since a user can
     * only ever act on their own wallet via $request->user()->wallet in the routes as written,
     * making a genuine WalletPolicy denial unreachable through the real HTTP routes.
     */
    public function test_access_denied_renders_as_json_with_generic_forbidden_code_for_json_requests(): void
    {
        Route::get('/__test/access-denied', function () {
            throw new AccessDeniedHttpException('Acesso negado.');
        });

        $response = $this->getJson('/__test/access-denied');

        $response->assertStatus(403)
            ->assertJson(['message' => 'Acesso negado.', 'error_code' => 'forbidden']);
    }

    public function test_access_denied_falls_back_to_default_rendering_for_non_json_requests(): void
    {
        Route::get('/__test/access-denied-web', function () {
            throw new AccessDeniedHttpException('Acesso negado.');
        });

        $response = $this->get('/__test/access-denied-web');

        $response->assertStatus(403);
        $this->assertStringNotContainsString('application/json', (string) $response->headers->get('Content-Type'));
        $response->assertDontSee('"error_code"', false);
    }
}
