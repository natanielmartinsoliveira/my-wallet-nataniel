<?php

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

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

        // Deviation from brief: Laravel's ExceptionHandler::prepareException() unconditionally
        // converts AuthorizationException (when no explicit status is set, which is the case
        // for $this->authorize() policy failures) into AccessDeniedHttpException *before* any
        // custom render() callback is consulted. A callback typed on AuthorizationException
        // itself is therefore unreachable dead code. Rendering on AccessDeniedHttpException is
        // the type that actually reaches renderViaCallbacks() and is Laravel's documented way
        // to customize authorization-failure responses.
        //
        // This callback is shared by every policy denial that reaches an AccessDeniedHttpException
        // (TransactionPolicy::reverse, WalletPolicy::operate, ...), not just reversals, so:
        //  - it only produces JSON for requests that actually expect JSON (returning null falls
        //    through to Laravel's default rendering, e.g. a proper 403 page for web requests such
        //    as DashboardController::reverse's un-caught $this->authorize() call), and
        //  - the error_code is the generic 'forbidden', not reversal-specific.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, \Illuminate\Http\Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'error_code' => 'forbidden',
            ], 403);
        });
    })->create();
