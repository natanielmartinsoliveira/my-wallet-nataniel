<?php

namespace App\Http\Controllers;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Domain\Wallet\Actions\ReverseTransaction;
use App\Domain\Wallet\Actions\TransferMoney;
use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use App\Http\Requests\Web\DepositRequest;
use App\Http\Requests\Web\TransferRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request): View
    {
        $wallet = $request->user()->wallet;

        $entries = $wallet->entries()->with('transaction')->latest('id')->paginate(15);

        return view('dashboard', ['wallet' => $wallet, 'entries' => $entries]);
    }

    public function deposit(DepositRequest $request, DepositMoney $depositMoney): RedirectResponse
    {
        $depositMoney->execute($request->user()->wallet, $request->validated('amount'), $request->user());

        return redirect('/dashboard')->with('success', 'Depósito realizado com sucesso.');
    }

    public function transfer(TransferRequest $request, TransferMoney $transferMoney): RedirectResponse
    {
        $toUser = User::where('email', $request->validated('to_email'))->firstOrFail();

        try {
            $transferMoney->execute(
                $request->user()->wallet,
                $toUser->wallet,
                $request->validated('amount'),
                $request->user(),
            );
        } catch (InsufficientBalanceException|SelfTransferException $e) {
            return redirect('/dashboard')->with('error', $e->getMessage());
        }

        return redirect('/dashboard')->with('success', 'Transferência realizada com sucesso.');
    }

    public function reverse(Request $request, Transaction $transaction, ReverseTransaction $reverseTransaction): RedirectResponse
    {
        $this->authorize('reverse', $transaction);

        try {
            $reverseTransaction->execute($transaction, $request->user());
        } catch (TransactionAlreadyReversedException|NonReversibleTransactionException|UnauthorizedReversalException $e) {
            return redirect('/dashboard')->with('error', $e->getMessage());
        }

        return redirect('/dashboard')->with('success', 'Transação estornada com sucesso.');
    }
}
