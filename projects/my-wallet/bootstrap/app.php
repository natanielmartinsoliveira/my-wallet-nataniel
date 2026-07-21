<?php

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (InsufficientBalanceException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'insufficient_balance',
        ], 422));

        $exceptions->render(fn (SelfTransferException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'self_transfer',
        ], 422));

        $exceptions->render(fn (NonReversibleTransactionException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'non_reversible_transaction',
        ], 422));

        $exceptions->render(fn (TransactionAlreadyReversedException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'transaction_already_reversed',
        ], 409));

        $exceptions->render(fn (UnauthorizedReversalException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'unauthorized_reversal',
        ], 403));

        // Mantém as respostas de autorização consistentes para clientes da API.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'error_code' => 'forbidden',
            ], 403);
        });
    })->create();
