<?php

namespace App\Domain\Wallet\Actions;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

class RegisterUser
{
    public function execute(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password) {
            // The 'password' cast on User ('hashed') applies Hash::make() itself, and
            // guards against double-hashing via Hash::isHashed(), so the raw password
            // is passed straight through here.
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            Wallet::create([
                'user_id' => $user->id,
                'balance' => '0.00',
            ]);

            return $user->fresh('wallet');
        });
    }
}
