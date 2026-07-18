<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\RegisterUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_with_a_zero_balance_wallet(): void
    {
        $user = (new RegisterUser())->execute('Ada Lovelace', 'ada@example.com', 'password123');

        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertSame('ada@example.com', $user->email);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertNotNull($user->wallet);
        $this->assertSame('0.00', $user->wallet->balance);
    }
}
