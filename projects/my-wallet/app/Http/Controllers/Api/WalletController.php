<?php

namespace App\Http\Controllers\Api;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Domain\Wallet\Actions\TransferMoney;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DepositRequest;
use App\Http\Requests\Api\TransferRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $wallet = $request->user()->wallet;

        $this->authorize('operate', $wallet);

        return response()->json(['balance' => (string) $wallet->balance]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = $request->user()->wallet;

        $this->authorize('operate', $wallet);

        $entries = $wallet->entries()
            ->with('transaction')
            ->latest('id')
            ->paginate(15);

        return response()->json($entries);
    }

    public function deposit(DepositRequest $request, DepositMoney $depositMoney): JsonResponse
    {
        $wallet = $request->user()->wallet;

        $this->authorize('operate', $wallet);

        $transaction = $depositMoney->execute($wallet, $request->validated('amount'), $request->user());

        return response()->json([
            'transaction_id' => $transaction->id,
            'balance' => (string) $wallet->fresh()->balance,
        ], 201);
    }

    public function transfer(TransferRequest $request, TransferMoney $transferMoney): JsonResponse
    {
        $fromWallet = $request->user()->wallet;
        $toUser = User::where('email', $request->validated('to_email'))->firstOrFail();

        $this->authorize('operate', $fromWallet);

        $transaction = $transferMoney->execute(
            $fromWallet,
            $toUser->wallet,
            $request->validated('amount'),
            $request->user(),
        );

        return response()->json([
            'transaction_id' => $transaction->id,
            'balance' => (string) $fromWallet->fresh()->balance,
        ], 201);
    }
}
