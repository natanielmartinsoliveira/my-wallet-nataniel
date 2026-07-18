<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wallet;

class WalletPolicy
{
    public function operate(User $user, Wallet $wallet): bool
    {
        return $user->id === $wallet->user_id;
    }
}
