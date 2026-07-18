<?php

namespace App\Http\Controllers\Api;

use App\Domain\Wallet\Actions\ReverseTransaction;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function reverse(Request $request, Transaction $transaction, ReverseTransaction $reverseTransaction): JsonResponse
    {
        $this->authorize('reverse', $transaction);

        $reversal = $reverseTransaction->execute($transaction, $request->user());

        $wallet = $request->user()->wallet->fresh();

        return response()->json([
            'transaction_id' => $reversal->id,
            'balance' => (string) $wallet->balance,
        ], 201);
    }
}
