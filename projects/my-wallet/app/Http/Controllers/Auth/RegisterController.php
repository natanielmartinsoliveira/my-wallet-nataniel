<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Wallet\Actions\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\RegisterRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegisterUser $registerUser): RedirectResponse
    {
        $user = $registerUser->execute(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
        );

        Auth::login($user);

        $request->session()->regenerate();

        return redirect('/dashboard');
    }
}
