<?php

namespace App\Domain\Wallet\Actions;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisterUser
{
    public function execute(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);

            Wallet::create([
                'user_id' => $user->id,
                'balance' => '0.00',
            ]);

            return $user->fresh('wallet');
        });
    }
}
