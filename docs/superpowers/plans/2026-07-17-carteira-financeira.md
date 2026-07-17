# Carteira Financeira Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a Laravel 12 wallet API + minimal web UI where users register, authenticate, deposit, transfer, and reverse transactions, backed by an auditable double-entry ledger in MySQL.

**Architecture:** Standard Laravel layering — thin Controllers (HTTP + Form Request validation) call framework-agnostic Actions in `app/Domain/Wallet/Actions` that own all money-moving business rules and persist through a shared ledger-recording trait; Eloquent models represent `User`, `Wallet`, `Transaction`, `TransactionEntry`; Policies gate ownership/participation; domain exceptions map to HTTP responses centrally.

**Tech Stack:** Laravel 12, PHP 8.3 (container) / PHP 8.5 (local dev via Herd, used to run tests fast), MySQL 8 (runtime), SQLite in-memory (test suite, already configured in `phpunit.xml`), Sanctum (API tokens), PHPUnit.

## Global Constraints

- Money is always `DECIMAL(15,2)` in the DB and a numeric string (`"12.50"`) in PHP — never float. All arithmetic goes through `bcadd`/`bcmul`/`bccomp` (bcmath, confirmed available both in the container and locally).
- Every balance-mutating operation runs inside `DB::transaction()` with `lockForUpdate()` on every wallet touched, locked in ascending `wallet.id` order.
- A transfer requires `balance >= amount` on the source wallet; a deposit never checks balance and always succeeds; a reversal is allowed to drive a wallet negative.
- A transaction can be reversed by the sender or the receiver, at any time, exactly once; a reversal transaction itself can never be reversed.
- Domain exceptions live in `app/Domain/Wallet/Exceptions` and are mapped centrally in `bootstrap/app.php` to JSON `{"message": ..., "error_code": ...}` responses — controllers never catch them.
- All new code lives under `projects/my-wallet/`. The parent repo's `docker-compose.yml`, `php.dockerfile`, and `confs/servers/server.conf` are edited directly (now writable) to point at `my-wallet` on `php:8.3-fpm`.
- Test suite runs against SQLite in-memory (already wired in `phpunit.xml`); no Docker/MySQL required to run `php artisan test` during development — only needed for the final end-to-end verification task.
- Run commands via the native Herd PHP/Composer inside WSL: `wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && <command>"`. Use `docker compose` (from the repo root) only for the infra task and the final verification task.

---

### Task 1: Infrastructure — Docker points at my-wallet, Sanctum installed

**Files:**
- Modify: `docker-compose.yml` (repo root)
- Modify: `php.dockerfile` (repo root)
- Modify: `confs/servers/server.conf`
- Modify: `projects/my-wallet/.env`
- Modify: `projects/my-wallet/.env.example`
- Modify: `projects/my-wallet/composer.json` (via `composer require`, not hand edit)
- Modify: `projects/my-wallet/bootstrap/app.php`
- Create: `projects/my-wallet/routes/api.php`
- Modify: `projects/my-wallet/app/Models/User.php`

**Interfaces:**
- Produces: `routes/api.php` registered in `bootstrap/app.php` via `withRouting(api: ...)`; `auth:sanctum` middleware available; `User` has `HasApiTokens`.

- [ ] **Step 1: Point Docker at `my-wallet` on PHP 8.3**

Edit `docker-compose.yml` — change the `php` service:

```yaml
    php:
      build:
        dockerfile: ./php.dockerfile
        context: .
      image: php:8.3-fpm
      container_name: webdev-php
      volumes: 
        - ./projects:/var/www/projects
      ports: 
        - "9000:9000"
      networks: 
        - web-dev
      entrypoint: sh
      command: > 
          -c "chmod -R 777 /var/www/projects/my-wallet/storage 
          && composer install --working-dir=/var/www/projects/my-wallet 
          && php /var/www/projects/my-wallet/artisan key:generate && php-fpm"
```

(Only the two `example-app` occurrences under `php.command` change to `my-wallet`, and `image:` changes to `php:8.3-fpm`. Leave `web-server` and `db` services untouched.)

- [ ] **Step 2: Bump the container base image to PHP 8.3 and add bcmath**

Edit `php.dockerfile` line 1 and the extension install line:

```dockerfile
FROM php:8.3-fpm
```

Add `bcmath` to the existing `docker-php-ext-install` line so it reads:

```dockerfile
    && docker-php-ext-install mysqli pdo pdo_mysql bcmath && docker-php-ext-enable pdo_mysql
```

- [ ] **Step 3: Point nginx at `my-wallet`**

Edit `confs/servers/server.conf` line 4:

```nginx
    root /var/www/projects/my-wallet/public;
```

- [ ] **Step 4: Configure `.env` and `.env.example` for MySQL**

Edit `projects/my-wallet/.env`, replacing the `DB_CONNECTION=sqlite` block:

```env
APP_URL=http://localhost:8082

DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=test_db
DB_USERNAME=devuser
DB_PASSWORD=devpass
```

Apply the same `DB_*` block (plus `APP_URL`) to `projects/my-wallet/.env.example` so a fresh clone is reproducible. Leave every other line in both files untouched.

- [ ] **Step 5: Install Sanctum and wire up the API**

Run (this actually executes — Composer/PHP are reachable):

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && composer require laravel/sanctum"
```

Expected: composer resolves and adds `laravel/sanctum` to `composer.json`/`composer.lock`, no errors.

Then run:

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan install:api --without-migration-prompt"
```

Expected: creates `routes/api.php` with the default `/api/user` route, publishes Sanctum's migration into `database/migrations`, and registers `api:` routing + `EnsureFrontendRequestsAreStateful`/`auth:sanctum` wiring in `bootstrap/app.php` automatically. Read the resulting `bootstrap/app.php` and `routes/api.php` afterward to confirm — if `install:api` didn't run (e.g. command not found on this Laravel version), wire manually:

```php
// bootstrap/app.php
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
        //
    })->create();
```

```php
// routes/api.php
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
```

- [ ] **Step 6: Add `HasApiTokens` to `User`**

Edit `projects/my-wallet/app/Models/User.php` — add the import and trait:

```php
use Laravel\Sanctum\HasApiTokens;
```

```php
    use HasApiTokens, HasFactory, Notifiable;
```

- [ ] **Step 7: Run the newly-published Sanctum migration against SQLite to confirm it's valid**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan migrate --env=testing --database=sqlite 2>&1 || php artisan test --filter=nonexistent"
```

Simpler and equivalent: just run the existing test suite, which boots an in-memory SQLite DB and runs every migration:

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test"
```

Expected: PASS (no tests yet, or the default `ExampleTest` passes) — this confirms Sanctum's migration is syntactically valid and the app boots.

- [ ] **Step 8: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add docker-compose.yml php.dockerfile confs/servers/server.conf projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'chore: point docker at my-wallet on php 8.3, install sanctum'"
```

---

### Task 2: Ledger schema — migrations, models, factories

**Files:**
- Create: `projects/my-wallet/database/migrations/2026_07_17_100000_create_wallets_table.php`
- Create: `projects/my-wallet/database/migrations/2026_07_17_100001_create_transactions_table.php`
- Create: `projects/my-wallet/database/migrations/2026_07_17_100002_create_transaction_entries_table.php`
- Create: `projects/my-wallet/app/Models/Wallet.php`
- Create: `projects/my-wallet/app/Models/Transaction.php`
- Create: `projects/my-wallet/app/Models/TransactionEntry.php`
- Modify: `projects/my-wallet/app/Models/User.php`
- Create: `projects/my-wallet/database/factories/WalletFactory.php`
- Create: `projects/my-wallet/database/factories/TransactionFactory.php`
- Test: `projects/my-wallet/tests/Unit/WalletLedgerSchemaTest.php`

**Interfaces:**
- Produces: `User::wallet(): HasOne<Wallet>`; `Wallet::user(): BelongsTo<User>`, `Wallet::entries(): HasMany<TransactionEntry>`; `Transaction::entries(): HasMany<TransactionEntry>`, `Transaction::involvesUser(int $userId): bool`, constants `Transaction::TYPE_DEPOSIT`/`TYPE_TRANSFER`/`TYPE_REVERSAL`, `Transaction::STATUS_COMPLETED`/`STATUS_REVERSED`; `TransactionEntry::transaction(): BelongsTo`, `TransactionEntry::wallet(): BelongsTo`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Unit/WalletLedgerSchemaTest.php`:

```php
<?php

namespace Tests\Unit;

use App\Models\Transaction;
use App\Models\TransactionEntry;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletLedgerSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_a_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory())->create();

        $this->assertInstanceOf(Wallet::class, $user->wallet);
        $this->assertSame($user->id, $user->wallet->user_id);
    }

    public function test_transaction_entries_belong_to_transaction_and_wallet(): void
    {
        $wallet = Wallet::factory()->create();
        $transaction = Transaction::factory()->create();

        $entry = TransactionEntry::create([
            'transaction_id' => $transaction->id,
            'wallet_id' => $wallet->id,
            'amount' => '10.00',
        ]);

        $this->assertTrue($transaction->entries->contains($entry));
        $this->assertTrue($wallet->entries->contains($entry));
        $this->assertSame('10.00', $entry->amount);
    }

    public function test_transaction_involves_user_checks_entry_wallets(): void
    {
        $owner = User::factory()->has(Wallet::factory())->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $transaction = Transaction::factory()->create();

        TransactionEntry::create([
            'transaction_id' => $transaction->id,
            'wallet_id' => $owner->wallet->id,
            'amount' => '5.00',
        ]);

        $this->assertTrue($transaction->involvesUser($owner->id));
        $this->assertFalse($transaction->involvesUser($stranger->id));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/WalletLedgerSchemaTest.php"
```

Expected: FAIL — `Wallet`/`Transaction`/`TransactionEntry` classes and the `wallets`/`transactions`/`transaction_entries` tables don't exist yet.

- [ ] **Step 3: Create the migrations**

`database/migrations/2026_07_17_100000_create_wallets_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
```

`database/migrations/2026_07_17_100001_create_transactions_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['deposit', 'transfer', 'reversal']);
            $table->enum('status', ['completed', 'reversed'])->default('completed');
            $table->foreignId('initiated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
```

`database/migrations/2026_07_17_100002_create_transaction_entries_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_entries');
    }
};
```

- [ ] **Step 4: Create the models**

`app/Models/Wallet.php`:

```php
<?php

namespace App\Models;

use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'balance'];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TransactionEntry::class);
    }
}
```

`app/Models/Transaction.php`:

```php
<?php

namespace App\Models;

use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_TRANSFER = 'transfer';

    public const TYPE_REVERSAL = 'reversal';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REVERSED = 'reversed';

    protected $fillable = ['type', 'status', 'initiated_by_user_id', 'reversed_transaction_id'];

    public function entries(): HasMany
    {
        return $this->hasMany(TransactionEntry::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_user_id');
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_transaction_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_transaction_id');
    }

    public function involvesUser(int $userId): bool
    {
        return $this->entries()
            ->whereHas('wallet', fn ($query) => $query->where('user_id', $userId))
            ->exists();
    }
}
```

`app/Models/TransactionEntry.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionEntry extends Model
{
    protected $fillable = ['transaction_id', 'wallet_id', 'amount'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
```

Edit `app/Models/User.php` — add the relation (after the `casts()` method, still inside the class):

```php
    public function wallet(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Wallet::class);
    }
```

- [ ] **Step 5: Create the factories**

`database/factories/WalletFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Wallet> */
class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'balance' => '0.00',
        ];
    }
}
```

`database/factories/TransactionFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Transaction> */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    public function definition(): array
    {
        return [
            'type' => Transaction::TYPE_DEPOSIT,
            'status' => Transaction::STATUS_COMPLETED,
            'initiated_by_user_id' => null,
            'reversed_transaction_id' => null,
        ];
    }
}
```

- [ ] **Step 6: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/WalletLedgerSchemaTest.php"
```

Expected: PASS (3 tests).

- [ ] **Step 7: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add wallet ledger schema (wallets, transactions, transaction_entries)'"
```

---

### Task 3: Shared ledger-recording trait + `RegisterUser` action

**Files:**
- Create: `projects/my-wallet/app/Domain/Wallet/Support/RecordsLedgerEntries.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Actions/RegisterUser.php`
- Test: `projects/my-wallet/tests/Unit/Domain/Wallet/RegisterUserTest.php`

**Interfaces:**
- Consumes: `Transaction`/`TransactionEntry`/`Wallet` models from Task 2.
- Produces: `RecordsLedgerEntries::recordTransaction(string $type, array $entries, ?int $initiatedByUserId, ?int $reversedTransactionId, ?callable $beforeApply = null): Transaction` where `$entries` is `array<int, array{wallet_id: int, amount: string}>` and `$beforeApply` receives `Illuminate\Support\Collection<int, Wallet>` keyed by wallet id, locked, before entries are persisted. `RegisterUser::execute(string $name, string $email, string $password): User`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Unit/Domain/Wallet/RegisterUserTest.php`:

```php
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
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/RegisterUserTest.php"
```

Expected: FAIL — `App\Domain\Wallet\Actions\RegisterUser` doesn't exist.

- [ ] **Step 3: Write the ledger-recording trait**

Create `app/Domain/Wallet/Support/RecordsLedgerEntries.php`:

```php
<?php

namespace App\Domain\Wallet\Support;

use App\Models\Transaction;
use App\Models\TransactionEntry;
use App\Models\Wallet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

trait RecordsLedgerEntries
{
    /**
     * @param  array<int, array{wallet_id: int, amount: string}>  $entries
     * @param  (callable(Collection<int, Wallet>): void)|null  $beforeApply
     */
    protected function recordTransaction(
        string $type,
        array $entries,
        ?int $initiatedByUserId,
        ?int $reversedTransactionId,
        ?callable $beforeApply = null,
    ): Transaction {
        return DB::transaction(function () use ($type, $entries, $initiatedByUserId, $reversedTransactionId, $beforeApply) {
            $walletIds = collect($entries)->pluck('wallet_id')->unique()->sort()->values();

            $wallets = Wallet::whereIn('id', $walletIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($beforeApply !== null) {
                $beforeApply($wallets);
            }

            $transaction = Transaction::create([
                'type' => $type,
                'status' => Transaction::STATUS_COMPLETED,
                'initiated_by_user_id' => $initiatedByUserId,
                'reversed_transaction_id' => $reversedTransactionId,
            ]);

            foreach ($entries as $entry) {
                TransactionEntry::create([
                    'transaction_id' => $transaction->id,
                    'wallet_id' => $entry['wallet_id'],
                    'amount' => $entry['amount'],
                ]);

                $wallet = $wallets[$entry['wallet_id']];
                $wallet->balance = bcadd((string) $wallet->balance, $entry['amount'], 2);
                $wallet->save();
            }

            return $transaction->fresh('entries');
        });
    }
}
```

- [ ] **Step 4: Write `RegisterUser`**

Create `app/Domain/Wallet/Actions/RegisterUser.php`:

```php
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
```

- [ ] **Step 5: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/RegisterUserTest.php"
```

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add ledger-recording trait and RegisterUser action'"
```

---

### Task 4: `DepositMoney` action

**Files:**
- Create: `projects/my-wallet/app/Domain/Wallet/Actions/DepositMoney.php`
- Test: `projects/my-wallet/tests/Unit/Domain/Wallet/DepositMoneyTest.php`

**Interfaces:**
- Consumes: `RecordsLedgerEntries` trait (Task 3).
- Produces: `DepositMoney::execute(Wallet $wallet, string $amount, ?User $initiator = null): Transaction`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Unit/Domain/Wallet/DepositMoneyTest.php`:

```php
<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_credits_the_wallet_and_records_a_deposit_transaction(): void
    {
        $wallet = Wallet::factory()->create(['balance' => '10.00']);

        $transaction = (new DepositMoney())->execute($wallet, '5.50');

        $this->assertSame(Transaction::TYPE_DEPOSIT, $transaction->type);
        $this->assertSame('15.50', $wallet->fresh()->balance);
        $this->assertCount(1, $transaction->entries);
        $this->assertSame('5.50', $transaction->entries->first()->amount);
    }

    public function test_it_credits_a_negative_balance_wallet_without_restriction(): void
    {
        $wallet = Wallet::factory()->create(['balance' => '-20.00']);

        (new DepositMoney())->execute($wallet, '5.00');

        $this->assertSame('-15.00', $wallet->fresh()->balance);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/DepositMoneyTest.php"
```

Expected: FAIL — `DepositMoney` doesn't exist.

- [ ] **Step 3: Write `DepositMoney`**

Create `app/Domain/Wallet/Actions/DepositMoney.php`:

```php
<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;

class DepositMoney
{
    use RecordsLedgerEntries;

    public function execute(Wallet $wallet, string $amount, ?User $initiator = null): Transaction
    {
        return $this->recordTransaction(
            type: Transaction::TYPE_DEPOSIT,
            entries: [
                ['wallet_id' => $wallet->id, 'amount' => $amount],
            ],
            initiatedByUserId: $initiator?->id,
            reversedTransactionId: null,
        );
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/DepositMoneyTest.php"
```

Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add DepositMoney action'"
```

---

### Task 5: `TransferMoney` action + exceptions

**Files:**
- Create: `projects/my-wallet/app/Domain/Wallet/Exceptions/InsufficientBalanceException.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Exceptions/SelfTransferException.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Actions/TransferMoney.php`
- Test: `projects/my-wallet/tests/Unit/Domain/Wallet/TransferMoneyTest.php`

**Interfaces:**
- Consumes: `RecordsLedgerEntries` (Task 3).
- Produces: `TransferMoney::execute(Wallet $from, Wallet $to, string $amount, User $initiator): Transaction`, throwing `InsufficientBalanceException` or `SelfTransferException`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Unit/Domain/Wallet/TransferMoneyTest.php`:

```php
<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\TransferMoney;
use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_moves_balance_from_sender_to_receiver(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();

        $transaction = (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '30.00', $sender);

        $this->assertSame(Transaction::TYPE_TRANSFER, $transaction->type);
        $this->assertSame('70.00', $sender->wallet->fresh()->balance);
        $this->assertSame('40.00', $receiver->wallet->fresh()->balance);
        $this->assertCount(2, $transaction->entries);
    }

    public function test_it_rejects_transfer_with_insufficient_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $this->expectException(InsufficientBalanceException::class);

        (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '30.00', $sender);

        $this->assertSame('10.00', $sender->wallet->fresh()->balance);
    }

    public function test_it_rejects_transfer_to_own_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();

        $this->expectException(SelfTransferException::class);

        (new TransferMoney())->execute($user->wallet, $user->wallet, '10.00', $user);
    }

    public function test_two_sequential_transfers_cannot_overdraw_the_wallet(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiverA = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $receiverB = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        (new TransferMoney())->execute($sender->wallet, $receiverA->wallet, '40.00', $sender);

        $this->expectException(InsufficientBalanceException::class);

        (new TransferMoney())->execute($sender->wallet->fresh(), $receiverB->wallet, '40.00', $sender);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/TransferMoneyTest.php"
```

Expected: FAIL — `TransferMoney` and the two exception classes don't exist.

- [ ] **Step 3: Write the exceptions**

Create `app/Domain/Wallet/Exceptions/InsufficientBalanceException.php`:

```php
<?php

namespace App\Domain\Wallet\Exceptions;

class InsufficientBalanceException extends \RuntimeException
{
}
```

Create `app/Domain/Wallet/Exceptions/SelfTransferException.php`:

```php
<?php

namespace App\Domain\Wallet\Exceptions;

class SelfTransferException extends \RuntimeException
{
}
```

- [ ] **Step 4: Write `TransferMoney`**

Create `app/Domain/Wallet/Actions/TransferMoney.php`:

```php
<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\SelfTransferException;
use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Collection;

class TransferMoney
{
    use RecordsLedgerEntries;

    public function execute(Wallet $from, Wallet $to, string $amount, User $initiator): Transaction
    {
        if ($from->id === $to->id) {
            throw new SelfTransferException('Não é possível transferir para a própria carteira.');
        }

        return $this->recordTransaction(
            type: Transaction::TYPE_TRANSFER,
            entries: [
                ['wallet_id' => $from->id, 'amount' => bcmul($amount, '-1', 2)],
                ['wallet_id' => $to->id, 'amount' => $amount],
            ],
            initiatedByUserId: $initiator->id,
            reversedTransactionId: null,
            beforeApply: function (Collection $wallets) use ($from, $amount) {
                if (bccomp((string) $wallets[$from->id]->balance, $amount, 2) < 0) {
                    throw new InsufficientBalanceException('Saldo insuficiente para realizar a transferência.');
                }
            },
        );
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/TransferMoneyTest.php"
```

Expected: PASS (4 tests).

- [ ] **Step 6: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add TransferMoney action with balance and self-transfer checks'"
```

---

### Task 6: `ReverseTransaction` action + exceptions

**Files:**
- Create: `projects/my-wallet/app/Domain/Wallet/Exceptions/TransactionAlreadyReversedException.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Exceptions/UnauthorizedReversalException.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Exceptions/NonReversibleTransactionException.php`
- Create: `projects/my-wallet/app/Domain/Wallet/Actions/ReverseTransaction.php`
- Test: `projects/my-wallet/tests/Unit/Domain/Wallet/ReverseTransactionTest.php`

**Interfaces:**
- Consumes: `RecordsLedgerEntries` (Task 3), `Transaction::involvesUser` (Task 2), `DepositMoney`/`TransferMoney` (Tasks 4–5) to set up test fixtures.
- Produces: `ReverseTransaction::execute(Transaction $transaction, User $requester): Transaction`, throwing `TransactionAlreadyReversedException`, `UnauthorizedReversalException`, or `NonReversibleTransactionException`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Unit/Domain/Wallet/ReverseTransactionTest.php`:

```php
<?php

namespace Tests\Unit\Domain\Wallet;

use App\Domain\Wallet\Actions\DepositMoney;
use App\Domain\Wallet\Actions\ReverseTransaction;
use App\Domain\Wallet\Actions\TransferMoney;
use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReverseTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reverses_a_deposit_and_pulls_the_balance_back(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');

        $reversal = (new ReverseTransaction())->execute($deposit, $user);

        $this->assertSame(Transaction::TYPE_REVERSAL, $reversal->type);
        $this->assertSame('0.00', $user->wallet->fresh()->balance);
        $this->assertSame(Transaction::STATUS_REVERSED, $deposit->fresh()->status);
    }

    public function test_it_reverses_a_transfer_and_can_leave_the_receiver_negative(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $transfer = (new TransferMoney())->execute($sender->wallet, $receiver->wallet, '50.00', $sender);

        // Receiver already spent part of it before the reversal is requested.
        (new TransferMoney())->execute($receiver->wallet->fresh(), $sender->wallet->fresh(), '30.00', $receiver);

        $reversal = (new ReverseTransaction())->execute($transfer, $sender);

        $this->assertSame(Transaction::TYPE_REVERSAL, $reversal->type);
        $this->assertSame('80.00', $sender->wallet->fresh()->balance);
        $this->assertSame('-30.00', $receiver->wallet->fresh()->balance);
    }

    public function test_it_rejects_reversing_the_same_transaction_twice(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');
        (new ReverseTransaction())->execute($deposit, $user);

        $this->expectException(TransactionAlreadyReversedException::class);

        (new ReverseTransaction())->execute($deposit->fresh(), $user);
    }

    public function test_it_rejects_reversal_by_a_non_participant(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');

        $this->expectException(UnauthorizedReversalException::class);

        (new ReverseTransaction())->execute($deposit, $stranger);
    }

    public function test_it_rejects_reversing_a_reversal(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $deposit = (new DepositMoney())->execute($user->wallet, '20.00');
        $reversal = (new ReverseTransaction())->execute($deposit, $user);

        $this->expectException(NonReversibleTransactionException::class);

        (new ReverseTransaction())->execute($reversal, $user);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/ReverseTransactionTest.php"
```

Expected: FAIL — `ReverseTransaction` and the three exception classes don't exist.

- [ ] **Step 3: Write the exceptions**

Create `app/Domain/Wallet/Exceptions/TransactionAlreadyReversedException.php`:

```php
<?php

namespace App\Domain\Wallet\Exceptions;

class TransactionAlreadyReversedException extends \RuntimeException
{
}
```

Create `app/Domain/Wallet/Exceptions/UnauthorizedReversalException.php`:

```php
<?php

namespace App\Domain\Wallet\Exceptions;

class UnauthorizedReversalException extends \RuntimeException
{
}
```

Create `app/Domain/Wallet/Exceptions/NonReversibleTransactionException.php`:

```php
<?php

namespace App\Domain\Wallet\Exceptions;

class NonReversibleTransactionException extends \RuntimeException
{
}
```

- [ ] **Step 4: Write `ReverseTransaction`**

Create `app/Domain/Wallet/Actions/ReverseTransaction.php`:

```php
<?php

namespace App\Domain\Wallet\Actions;

use App\Domain\Wallet\Exceptions\NonReversibleTransactionException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use App\Domain\Wallet\Support\RecordsLedgerEntries;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReverseTransaction
{
    use RecordsLedgerEntries;

    public function execute(Transaction $transaction, User $requester): Transaction
    {
        if ($transaction->type === Transaction::TYPE_REVERSAL) {
            throw new NonReversibleTransactionException('Um estorno não pode ser estornado.');
        }

        if ($transaction->status === Transaction::STATUS_REVERSED) {
            throw new TransactionAlreadyReversedException('Esta transação já foi estornada.');
        }

        if (! $transaction->involvesUser($requester->id)) {
            throw new UnauthorizedReversalException('Você não participa desta transação.');
        }

        return DB::transaction(function () use ($transaction, $requester) {
            $reversal = $this->recordTransaction(
                type: Transaction::TYPE_REVERSAL,
                entries: $transaction->entries->map(fn ($entry) => [
                    'wallet_id' => $entry->wallet_id,
                    'amount' => bcmul((string) $entry->amount, '-1', 2),
                ])->all(),
                initiatedByUserId: $requester->id,
                reversedTransactionId: $transaction->id,
            );

            $transaction->update(['status' => Transaction::STATUS_REVERSED]);

            return $reversal;
        });
    }
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Unit/Domain/Wallet/ReverseTransactionTest.php"
```

Expected: PASS (5 tests).

- [ ] **Step 6: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add ReverseTransaction action'"
```

---

### Task 7: Exception-to-HTTP mapping + base Controller authorization

**Files:**
- Modify: `projects/my-wallet/bootstrap/app.php`
- Modify: `projects/my-wallet/app/Http/Controllers/Controller.php`
- Test: `projects/my-wallet/tests/Feature/DomainExceptionRenderingTest.php`

**Interfaces:**
- Consumes: the 5 domain exceptions (Tasks 5–6).
- Produces: every domain exception rendered as `response()->json(['message' => ..., 'error_code' => ...], $status)` for API requests; `Controller` now has `authorize()` available via `AuthorizesRequests`.

- [ ] **Step 1: Write the failing test**

This test hits a throwaway route registered inline to prove the render mapping works in isolation, before any real controller exists.

Create `projects/my-wallet/tests/Feature/DomainExceptionRenderingTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Domain\Wallet\Exceptions\InsufficientBalanceException;
use App\Domain\Wallet\Exceptions\TransactionAlreadyReversedException;
use App\Domain\Wallet\Exceptions\UnauthorizedReversalException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DomainExceptionRenderingTest extends TestCase
{
    public function test_insufficient_balance_renders_as_422(): void
    {
        Route::get('/__test/insufficient-balance', function () {
            throw new InsufficientBalanceException('Saldo insuficiente.');
        });

        $response = $this->getJson('/__test/insufficient-balance');

        $response->assertStatus(422)
            ->assertJson(['message' => 'Saldo insuficiente.', 'error_code' => 'insufficient_balance']);
    }

    public function test_transaction_already_reversed_renders_as_409(): void
    {
        Route::get('/__test/already-reversed', function () {
            throw new TransactionAlreadyReversedException('Já estornada.');
        });

        $response = $this->getJson('/__test/already-reversed');

        $response->assertStatus(409)
            ->assertJson(['message' => 'Já estornada.', 'error_code' => 'transaction_already_reversed']);
    }

    public function test_unauthorized_reversal_renders_as_403(): void
    {
        Route::get('/__test/unauthorized-reversal', function () {
            throw new UnauthorizedReversalException('Sem permissão.');
        });

        $response = $this->getJson('/__test/unauthorized-reversal');

        $response->assertStatus(403)
            ->assertJson(['message' => 'Sem permissão.', 'error_code' => 'unauthorized_reversal']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/DomainExceptionRenderingTest.php"
```

Expected: FAIL — all three return 500 (unhandled exception), not the mapped status.

- [ ] **Step 3: Wire up the exception mapping**

Edit `bootstrap/app.php` — add the imports and fill in `withExceptions`:

```php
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
    })->create();
```

(Keep whatever `withRouting`/`withMiddleware` content Task 1's `install:api` step already produced — only the `withExceptions` closure body and the `use` imports are new. If `install:api` added an `api:` line already, don't duplicate it.)

- [ ] **Step 4: Add `AuthorizesRequests` to the base Controller**

Edit `app/Http/Controllers/Controller.php`:

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
```

- [ ] **Step 5: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/DomainExceptionRenderingTest.php"
```

Expected: PASS (3 tests).

- [ ] **Step 6: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: map domain exceptions to JSON HTTP responses'"
```

---

### Task 8: API auth — register, login, logout (Sanctum tokens)

**Files:**
- Create: `projects/my-wallet/app/Http/Requests/Api/RegisterRequest.php`
- Create: `projects/my-wallet/app/Http/Requests/Api/LoginRequest.php`
- Create: `projects/my-wallet/app/Http/Controllers/Api/AuthController.php`
- Modify: `projects/my-wallet/routes/api.php`
- Test: `projects/my-wallet/tests/Feature/Api/AuthTest.php`

**Interfaces:**
- Consumes: `RegisterUser` (Task 3).
- Produces: `POST /api/register` → 201 `{user, token}`; `POST /api/login` → 200 `{user, token}`; `POST /api/logout` (auth:sanctum) → 200 `{message}`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Feature/Api/AuthTest.php`:

```php
<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_a_user_with_a_wallet_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.email', 'ada@example.com')
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
        $user = User::where('email', 'ada@example.com')->first();
        $this->assertNotNull($user->wallet);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $response = $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_login_returns_a_token_for_valid_credentials(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)->assertJsonStructure(['user', 'token']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $response = $this->postJson('/api/login', [
            'email' => 'ada@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);
        $token = $register->json('token');

        $response = $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/logout');
        $response->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/wallet')
            ->assertStatus(401);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/AuthTest.php"
```

Expected: FAIL — `/api/register` and `/api/login` routes (404) don't exist yet, and `/api/wallet` (Task 9) doesn't exist yet either — that's fine, this task's own assertions on register/login/logout will fail with 404 first.

- [ ] **Step 3: Write the Form Requests**

Create `app/Http/Requests/Api/RegisterRequest.php`:

```php
<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
```

Create `app/Http/Requests/Api/LoginRequest.php`:

```php
<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
```

- [ ] **Step 4: Write `AuthController`**

Create `app/Http/Controllers/Api/AuthController.php`:

```php
<?php

namespace App\Http\Controllers\Api;

use App\Domain\Wallet\Actions\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $user = $registerUser->execute(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
        );

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'token' => $user->createToken('api')->plainTextToken,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout realizado com sucesso.']);
    }
}
```

- [ ] **Step 5: Wire the routes**

Replace the contents of `routes/api.php`:

```php
<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
});
```

- [ ] **Step 6: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/AuthTest.php"
```

Expected: FAIL only on `test_logout_revokes_the_current_token`'s last assertion (`/api/wallet` doesn't exist until Task 9 — expect 404, not 401). Everything else PASSES. This is expected at this point in the plan; Task 9 will make the full file green — re-run the whole file after Task 9 to confirm.

- [ ] **Step 7: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add API register/login/logout with sanctum tokens'"
```

---

### Task 9: API wallet endpoints — balance, statement, deposit, transfer

**Files:**
- Create: `projects/my-wallet/app/Policies/WalletPolicy.php`
- Create: `projects/my-wallet/app/Http/Requests/Api/DepositRequest.php`
- Create: `projects/my-wallet/app/Http/Requests/Api/TransferRequest.php`
- Create: `projects/my-wallet/app/Http/Controllers/Api/WalletController.php`
- Modify: `projects/my-wallet/routes/api.php`
- Test: `projects/my-wallet/tests/Feature/Api/WalletTest.php`

**Interfaces:**
- Consumes: `DepositMoney`, `TransferMoney` (Tasks 4–5), `InsufficientBalanceException` mapping (Task 7).
- Produces: `GET /api/wallet` → `{balance}`; `GET /api/wallet/transactions` → paginated entries; `POST /api/wallet/deposit` `{amount}` → 201 `{transaction_id, balance}`; `POST /api/wallet/transfer` `{to_email, amount}` → 201 `{transaction_id, balance}`. `WalletPolicy::operate(User $user, Wallet $wallet): bool`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Feature/Api/WalletTest.php`:

```php
<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/wallet')->assertStatus(401);
    }

    public function test_it_returns_the_authenticated_users_balance(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '42.00']))->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/wallet')
            ->assertStatus(200)
            ->assertJson(['balance' => '42.00']);
    }

    public function test_deposit_credits_the_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/wallet/deposit', ['amount' => '25.00']);

        $response->assertStatus(201)->assertJson(['balance' => '25.00']);
        $this->assertSame('25.00', $user->wallet->fresh()->balance);
    }

    public function test_deposit_rejects_non_positive_amount(): void
    {
        $user = User::factory()->has(Wallet::factory())->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/wallet/deposit', ['amount' => '0'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    public function test_transfer_moves_balance_to_the_recipient(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);

        $response->assertStatus(201)->assertJson(['balance' => '60.00']);
        $this->assertSame('40.00', $receiver->wallet->fresh()->balance);
    }

    public function test_transfer_with_insufficient_balance_returns_422_with_error_code(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();
        $receiver = User::factory()->has(Wallet::factory())->create();

        $this->actingAs($sender, 'sanctum')
            ->postJson('/api/wallet/transfer', ['to_email' => $receiver->email, 'amount' => '40.00'])
            ->assertStatus(422)
            ->assertJson(['error_code' => 'insufficient_balance']);
    }

    public function test_transfer_to_unknown_email_fails_validation(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '10.00']))->create();

        $this->actingAs($sender, 'sanctum')
            ->postJson('/api/wallet/transfer', ['to_email' => 'nobody@example.com', 'amount' => '5.00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('to_email');
    }

    public function test_transactions_endpoint_lists_the_users_ledger_entries(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/wallet/transactions');

        $response->assertStatus(200)->assertJsonCount(1, 'data');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/WalletTest.php"
```

Expected: FAIL — none of the `/api/wallet*` routes exist yet (404s).

- [ ] **Step 3: Write `WalletPolicy`**

Create `app/Policies/WalletPolicy.php`:

```php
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
```

- [ ] **Step 4: Write the Form Requests**

Create `app/Http/Requests/Api/DepositRequest.php`:

```php
<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class DepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
```

Create `app/Http/Requests/Api/TransferRequest.php`:

```php
<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class TransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to_email' => ['required', 'email', 'exists:users,email'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
```

- [ ] **Step 5: Write `WalletController`**

Create `app/Http/Controllers/Api/WalletController.php`:

```php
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
```

- [ ] **Step 6: Wire the routes**

Replace the contents of `routes/api.php`:

```php
<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
    Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('/wallet/transfer', [WalletController::class, 'transfer']);
});
```

- [ ] **Step 7: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/WalletTest.php tests/Feature/Api/AuthTest.php"
```

Expected: PASS (all of `WalletTest`, and `AuthTest`'s previously-pending `test_logout_revokes_the_current_token` now also passes since `/api/wallet` exists).

- [ ] **Step 8: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add API wallet balance, statement, deposit and transfer endpoints'"
```

---

### Task 10: API reversal endpoint

**Files:**
- Create: `projects/my-wallet/app/Policies/TransactionPolicy.php`
- Create: `projects/my-wallet/app/Http/Controllers/Api/TransactionController.php`
- Modify: `projects/my-wallet/routes/api.php`
- Test: `projects/my-wallet/tests/Feature/Api/TransactionReversalTest.php`

**Interfaces:**
- Consumes: `ReverseTransaction` (Task 6), its exception mappings (Task 7).
- Produces: `POST /api/transactions/{transaction}/reverse` → 201 `{transaction_id, balance}`. `TransactionPolicy::reverse(User $user, Transaction $transaction): bool`.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Feature/Api/TransactionReversalTest.php`:

```php
<?php

namespace Tests\Feature\Api;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionReversalTest extends TestCase
{
    use RefreshDatabase;

    public function test_sender_can_reverse_a_transfer(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $transferResponse = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);
        $transactionId = $transferResponse->json('transaction_id');

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(201)->assertJson(['balance' => '100.00']);
        $this->assertSame('0.00', $receiver->wallet->fresh()->balance);
    }

    public function test_receiver_can_also_reverse_a_transfer(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '100.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $transferResponse = $this->actingAs($sender, 'sanctum')->postJson('/api/wallet/transfer', [
            'to_email' => $receiver->email,
            'amount' => '40.00',
        ]);
        $transactionId = $transferResponse->json('transaction_id');

        $this->actingAs($receiver, 'sanctum')
            ->postJson("/api/transactions/{$transactionId}/reverse")
            ->assertStatus(201);
    }

    public function test_reversing_twice_returns_409(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $depositResponse = $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);
        $transactionId = $depositResponse->json('transaction_id');

        $this->actingAs($user, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response = $this->actingAs($user, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(409)->assertJson(['error_code' => 'transaction_already_reversed']);
    }

    public function test_a_non_participant_cannot_reverse_returns_403(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $stranger = User::factory()->has(Wallet::factory())->create();
        $depositResponse = $this->actingAs($user, 'sanctum')->postJson('/api/wallet/deposit', ['amount' => '10.00']);
        $transactionId = $depositResponse->json('transaction_id');

        $response = $this->actingAs($stranger, 'sanctum')->postJson("/api/transactions/{$transactionId}/reverse");

        $response->assertStatus(403)->assertJson(['error_code' => 'unauthorized_reversal']);
    }

    public function test_reversal_requires_authentication(): void
    {
        $transaction = Transaction::factory()->create();

        $this->postJson("/api/transactions/{$transaction->id}/reverse")->assertStatus(401);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/TransactionReversalTest.php"
```

Expected: FAIL — `/api/transactions/{transaction}/reverse` doesn't exist (404).

- [ ] **Step 3: Write `TransactionPolicy`**

Create `app/Policies/TransactionPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function reverse(User $user, Transaction $transaction): bool
    {
        return $transaction->involvesUser($user->id);
    }
}
```

- [ ] **Step 4: Write `TransactionController`**

Create `app/Http/Controllers/Api/TransactionController.php`:

```php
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
```

Note: `$this->authorize('reverse', $transaction)` runs before `ReverseTransaction::execute()`, so a non-participant gets `403` from the policy (not from the action's own `UnauthorizedReversalException`, which stays as defense-in-depth for any other caller of the action). Both map to the same `error_code` — the policy's failure uses Laravel's standard `AuthorizationException`, which is NOT one of the 5 mapped domain exceptions, so add one more render mapping.

- [ ] **Step 5: Map `AuthorizationException` to the same shape**

Edit `bootstrap/app.php`, add inside the `withExceptions` closure (after the existing five `$exceptions->render(...)` calls):

```php
        $exceptions->render(fn (\Illuminate\Auth\Access\AuthorizationException $e) => response()->json([
            'message' => $e->getMessage(),
            'error_code' => 'unauthorized_reversal',
        ], 403));
```

- [ ] **Step 6: Wire the route**

Add to `routes/api.php`, inside the `auth:sanctum` group (after the wallet routes):

```php
    Route::post('/transactions/{transaction}/reverse', [TransactionController::class, 'reverse']);
```

Add the import at the top of the file:

```php
use App\Http\Controllers\Api\TransactionController;
```

- [ ] **Step 7: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Api/TransactionReversalTest.php"
```

Expected: PASS (5 tests).

- [ ] **Step 8: Run the full suite so far**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test"
```

Expected: PASS, all tests green.

- [ ] **Step 9: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add API transaction reversal endpoint'"
```

---

### Task 11: Web auth (session-based register/login/logout)

**Files:**
- Create: `projects/my-wallet/app/Http/Requests/Web/RegisterRequest.php`
- Create: `projects/my-wallet/app/Http/Requests/Web/LoginRequest.php`
- Create: `projects/my-wallet/app/Http/Controllers/Auth/RegisterController.php`
- Create: `projects/my-wallet/app/Http/Controllers/Auth/LoginController.php`
- Create: `projects/my-wallet/resources/views/auth/register.blade.php`
- Create: `projects/my-wallet/resources/views/auth/login.blade.php`
- Modify: `projects/my-wallet/routes/web.php`
- Test: `projects/my-wallet/tests/Feature/Web/AuthTest.php`

**Interfaces:**
- Consumes: `RegisterUser` (Task 3).
- Produces: `GET/POST /register`, `GET/POST /login`, `POST /logout` — session-based, redirect to `/dashboard` on success.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Feature/Web/AuthTest.php`:

```php
<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_renders(): void
    {
        $this->get('/register')->assertStatus(200);
    }

    public function test_a_user_can_register_and_is_redirected_to_the_dashboard(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertStatus(200);
    }

    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        User::factory()->create([
            'email' => 'ada@example.com',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $response = $this->post('/login', [
            'email' => 'ada@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Web/AuthTest.php"
```

Expected: FAIL — `/register` and `/login` routes don't exist yet (404).

- [ ] **Step 3: Write the Form Requests**

Create `app/Http/Requests/Web/RegisterRequest.php`:

```php
<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
```

Create `app/Http/Requests/Web/LoginRequest.php`:

```php
<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
```

- [ ] **Step 4: Write the controllers**

Create `app/Http/Controllers/Auth/RegisterController.php`:

```php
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

        return redirect('/dashboard');
    }
}
```

Create `app/Http/Controllers/Auth/LoginController.php`:

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        if (! Auth::attempt($request->validated(), true)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
```

- [ ] **Step 5: Write minimal Blade views**

Create `resources/views/auth/register.blade.php`:

```blade
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Cadastro — Carteira</title>
</head>
<body>
    <h1>Cadastro</h1>

    @if ($errors->any())
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="/register">
        @csrf
        <label>Nome<br><input type="text" name="name" value="{{ old('name') }}"></label><br>
        <label>E-mail<br><input type="email" name="email" value="{{ old('email') }}"></label><br>
        <label>Senha<br><input type="password" name="password"></label><br>
        <button type="submit">Cadastrar</button>
    </form>

    <p><a href="/login">Já tenho conta</a></p>
</body>
</html>
```

Create `resources/views/auth/login.blade.php`:

```blade
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Entrar — Carteira</title>
</head>
<body>
    <h1>Entrar</h1>

    @if ($errors->any())
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="/login">
        @csrf
        <label>E-mail<br><input type="email" name="email" value="{{ old('email') }}"></label><br>
        <label>Senha<br><input type="password" name="password"></label><br>
        <button type="submit">Entrar</button>
    </form>

    <p><a href="/register">Criar conta</a></p>
</body>
</html>
```

- [ ] **Step 6: Wire the routes**

Replace the contents of `routes/web.php`:

```php
<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/login'));

Route::middleware('throttle:6,1')->group(function () {
    Route::get('/register', [RegisterController::class, 'create']);
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create']);
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->post('/logout', [LoginController::class, 'destroy']);
```

- [ ] **Step 7: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Web/AuthTest.php"
```

Expected: PASS (6 tests) — `test_a_user_can_log_out` will redirect to `/login`, which now exists.

- [ ] **Step 8: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add session-based web register/login/logout'"
```

---

### Task 12: Web dashboard (balance, statement, deposit/transfer/reverse forms)

**Files:**
- Create: `projects/my-wallet/app/Http/Controllers/DashboardController.php`
- Create: `projects/my-wallet/app/Http/Requests/Web/DepositRequest.php`
- Create: `projects/my-wallet/app/Http/Requests/Web/TransferRequest.php`
- Create: `projects/my-wallet/resources/views/dashboard.blade.php`
- Modify: `projects/my-wallet/routes/web.php`
- Test: `projects/my-wallet/tests/Feature/Web/DashboardTest.php`

**Interfaces:**
- Consumes: `DepositMoney`, `TransferMoney`, `ReverseTransaction` (Tasks 4, 5, 6), `WalletPolicy`, `TransactionPolicy` (Tasks 9–10).
- Produces: `GET /dashboard`, `POST /dashboard/deposit`, `POST /dashboard/transfer`, `POST /dashboard/transactions/{transaction}/reverse` — all `auth`-gated, redirecting back to `/dashboard` with flash messages.

- [ ] **Step 1: Write the failing test**

Create `projects/my-wallet/tests/Feature/Web/DashboardTest.php`:

```php
<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_it_shows_the_balance_and_statement(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '15.00']))->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200)->assertSee('15.00');
    }

    public function test_deposit_form_credits_the_wallet(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($user)->post('/dashboard/deposit', ['amount' => '10.00']);

        $response->assertRedirect('/dashboard');
        $this->assertSame('10.00', $user->wallet->fresh()->balance);
    }

    public function test_transfer_form_moves_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '50.00']))->create();
        $receiver = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();

        $response = $this->actingAs($sender)->post('/dashboard/transfer', [
            'to_email' => $receiver->email,
            'amount' => '20.00',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertSame('30.00', $sender->wallet->fresh()->balance);
        $this->assertSame('20.00', $receiver->wallet->fresh()->balance);
    }

    public function test_transfer_form_shows_error_on_insufficient_balance(): void
    {
        $sender = User::factory()->has(Wallet::factory(['balance' => '5.00']))->create();
        $receiver = User::factory()->has(Wallet::factory())->create();

        $response = $this->actingAs($sender)->post('/dashboard/transfer', [
            'to_email' => $receiver->email,
            'amount' => '20.00',
        ]);

        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');
        $this->assertSame('5.00', $sender->wallet->fresh()->balance);
    }

    public function test_reverse_form_reverses_a_transaction(): void
    {
        $user = User::factory()->has(Wallet::factory(['balance' => '0.00']))->create();
        $this->actingAs($user)->post('/dashboard/deposit', ['amount' => '10.00']);
        $transactionId = $user->wallet->fresh()->entries()->first()->transaction_id;

        $response = $this->actingAs($user)->post("/dashboard/transactions/{$transactionId}/reverse");

        $response->assertRedirect('/dashboard');
        $this->assertSame('0.00', $user->wallet->fresh()->balance);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Web/DashboardTest.php"
```

Expected: FAIL — `/dashboard*` routes don't exist yet (404).

- [ ] **Step 3: Write the Form Requests**

Create `app/Http/Requests/Web/DepositRequest.php`:

```php
<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class DepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
```

Create `app/Http/Requests/Web/TransferRequest.php`:

```php
<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class TransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to_email' => ['required', 'email', 'exists:users,email'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }
}
```

- [ ] **Step 4: Write `DashboardController`**

Create `app/Http/Controllers/DashboardController.php`:

```php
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
```

- [ ] **Step 5: Write the Blade view**

Create `resources/views/dashboard.blade.php`:

```blade
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Carteira</title>
</head>
<body>
    <h1>Minha carteira</h1>

    <form method="POST" action="/logout">
        @csrf
        <button type="submit">Sair</button>
    </form>

    @if (session('success'))
        <p>{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p>{{ session('error') }}</p>
    @endif

    <p>Saldo atual: <strong>{{ $wallet->balance }}</strong></p>

    <h2>Depositar</h2>
    <form method="POST" action="/dashboard/deposit">
        @csrf
        <label>Valor<br><input type="text" name="amount"></label>
        <button type="submit">Depositar</button>
    </form>

    <h2>Transferir</h2>
    <form method="POST" action="/dashboard/transfer">
        @csrf
        <label>E-mail do destinatário<br><input type="email" name="to_email"></label><br>
        <label>Valor<br><input type="text" name="amount"></label>
        <button type="submit">Transferir</button>
    </form>

    <h2>Extrato</h2>
    <table>
        <thead>
            <tr><th>Data</th><th>Tipo</th><th>Valor</th><th>Ação</th></tr>
        </thead>
        <tbody>
            @foreach ($entries as $entry)
                <tr>
                    <td>{{ $entry->created_at }}</td>
                    <td>{{ $entry->transaction->type }}</td>
                    <td>{{ $entry->amount }}</td>
                    <td>
                        @if ($entry->transaction->status !== 'reversed' && $entry->transaction->type !== 'reversal')
                            <form method="POST" action="/dashboard/transactions/{{ $entry->transaction_id }}/reverse">
                                @csrf
                                <button type="submit">Estornar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $entries->links() }}
</body>
</html>
```

- [ ] **Step 6: Wire the routes**

Add to `routes/web.php`, after the `require` imports add `DashboardController`:

```php
use App\Http\Controllers\DashboardController;
```

Append at the bottom of the file:

```php
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::post('/dashboard/deposit', [DashboardController::class, 'deposit']);
    Route::post('/dashboard/transfer', [DashboardController::class, 'transfer']);
    Route::post('/dashboard/transactions/{transaction}/reverse', [DashboardController::class, 'reverse']);
});
```

(Merge this into the existing `Route::middleware('auth')->post('/logout', ...)` line from Task 11 as one group rather than two separate `auth` middleware declarations — i.e. remove that single-line version and put `/logout` inside this same group too.)

- [ ] **Step 7: Run test to verify it passes**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test tests/Feature/Web/DashboardTest.php"
```

Expected: PASS (6 tests).

- [ ] **Step 8: Run the full suite**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test"
```

Expected: PASS, everything green.

- [ ] **Step 9: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'feat: add web dashboard with deposit, transfer and reverse forms'"
```

---

### Task 13: Documentation — README and Postman collection

**Files:**
- Modify: `projects/my-wallet/README.md`
- Create: `projects/my-wallet/docs/wallet.postman_collection.json`

**Interfaces:**
- None (documentation only; no code interfaces produced).

- [ ] **Step 1: Rewrite the project README**

Replace the contents of `projects/my-wallet/README.md`:

```markdown
# Carteira Financeira

API REST (+ telas web mínimas) de carteira financeira: cadastro, login,
depósito, transferência e estorno, com saldo apoiado por um ledger de
lançamentos auditável.

## Rodando localmente

A partir da raiz do repositório pai (`teste-dev-php`):

\`\`\`bash
docker-compose build
docker-compose up -d
docker-compose exec php bash
\`\`\`

Dentro do container:

\`\`\`bash
cd /var/www/projects/my-wallet
php artisan migrate
php artisan test
\`\`\`

A aplicação fica disponível em `http://localhost:8082`.

## Arquitetura

- **Controllers** (`app/Http/Controllers`) fazem só tradução HTTP e
  validação (Form Requests) — nenhuma regra de negócio.
- **Actions** (`app/Domain/Wallet/Actions`) concentram as regras de
  negócio financeiras (`RegisterUser`, `DepositMoney`, `TransferMoney`,
  `ReverseTransaction`), compartilhadas entre a API e as telas web.
- **Ledger**: cada depósito/transferência/estorno grava uma `transaction`
  com uma ou mais `transaction_entries` assinadas (crédito positivo,
  débito negativo). `wallets.balance` é um cache sempre reconstruível a
  partir da soma das entries. Estornar nunca edita histórico — cria uma
  nova transação com as entries invertidas.
- **Exceptions de domínio** (`app/Domain/Wallet/Exceptions`) são mapeadas
  centralmente em `bootstrap/app.php` para respostas JSON
  `{"message": ..., "error_code": ...}`.

## Endpoints

| Método | Rota | Auth | Descrição |
|---|---|---|---|
| POST | `/api/register` | — | Cria usuário + carteira (saldo 0), retorna token |
| POST | `/api/login` | — | Retorna token Sanctum |
| POST | `/api/logout` | Bearer | Revoga o token atual |
| GET | `/api/wallet` | Bearer | Saldo atual |
| GET | `/api/wallet/transactions` | Bearer | Extrato paginado |
| POST | `/api/wallet/deposit` | Bearer | `{amount}` — deposita |
| POST | `/api/wallet/transfer` | Bearer | `{to_email, amount}` — transfere |
| POST | `/api/transactions/{id}/reverse` | Bearer | Estorna uma transação da qual o usuário participa |

Exemplo de fluxo via curl:

\`\`\`bash
curl -X POST http://localhost:8082/api/register \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Ada","email":"ada@example.com","password":"password123"}'

curl -X POST http://localhost:8082/api/wallet/deposit \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "Authorization: Bearer <token>" -d '{"amount":"50.00"}'
\`\`\`

Telas web equivalentes em `/register`, `/login` e `/dashboard`.

## Testes

\`\`\`bash
php artisan test
\`\`\`

Roda contra SQLite em memória (configurado em `phpunit.xml`), sem
dependência do MySQL do Docker.
```

- [ ] **Step 2: Write the Postman collection**

Create `projects/my-wallet/docs/wallet.postman_collection.json`:

```json
{
  "info": {
    "name": "Carteira Financeira",
    "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"
  },
  "variable": [
    { "key": "base_url", "value": "http://localhost:8082" },
    { "key": "token", "value": "" }
  ],
  "item": [
    {
      "name": "Register",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Content-Type", "value": "application/json" }
        ],
        "url": "{{base_url}}/api/register",
        "body": {
          "mode": "raw",
          "raw": "{\"name\":\"Ada Lovelace\",\"email\":\"ada@example.com\",\"password\":\"password123\"}"
        }
      }
    },
    {
      "name": "Login",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Content-Type", "value": "application/json" }
        ],
        "url": "{{base_url}}/api/login",
        "body": {
          "mode": "raw",
          "raw": "{\"email\":\"ada@example.com\",\"password\":\"password123\"}"
        }
      }
    },
    {
      "name": "Logout",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/logout"
      }
    },
    {
      "name": "Get balance",
      "request": {
        "method": "GET",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/wallet"
      }
    },
    {
      "name": "Get statement",
      "request": {
        "method": "GET",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/wallet/transactions"
      }
    },
    {
      "name": "Deposit",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Content-Type", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/wallet/deposit",
        "body": { "mode": "raw", "raw": "{\"amount\":\"50.00\"}" }
      }
    },
    {
      "name": "Transfer",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Content-Type", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/wallet/transfer",
        "body": { "mode": "raw", "raw": "{\"to_email\":\"other@example.com\",\"amount\":\"10.00\"}" }
      }
    },
    {
      "name": "Reverse transaction",
      "request": {
        "method": "POST",
        "header": [
          { "key": "Accept", "value": "application/json" },
          { "key": "Authorization", "value": "Bearer {{token}}" }
        ],
        "url": "{{base_url}}/api/transactions/1/reverse"
      }
    }
  ]
}
```

- [ ] **Step 3: Commit**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' add projects/my-wallet && git -c safe.directory='*' -c user.email='38921977+natanielmartinsoliveira@users.noreply.github.com' -c user.name='Nataniel Martins de Oliveira' commit -m 'docs: rewrite README and add Postman collection'"
```

---

### Task 14: End-to-end verification against real Docker + MySQL

**Files:** none (verification only).

**Interfaces:** none.

- [ ] **Step 1: Build and start the real stack**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && docker compose build php && docker compose up -d"
```

Expected: all three services (`webdev-nginx`, `webdev-php`, `webdev-mysql`) start; the `php` container's entrypoint runs `composer install`, `chmod`, and `artisan key:generate` against `my-wallet` without error.

- [ ] **Step 2: Run migrations against real MySQL**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "docker compose exec php bash -c 'cd /var/www/projects/my-wallet && php artisan migrate --force'"
```

Expected: all migrations (including Sanctum's) run cleanly against `test_db`.

- [ ] **Step 3: Smoke-test the real HTTP stack**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "curl -s http://localhost:8082/up -o /dev/null -w '%{http_code}\n'"
wsl.exe -d Ubuntu-24.04 -- bash -lc "curl -s -X POST http://localhost:8082/api/register -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{\"name\":\"Smoke Test\",\"email\":\"smoke@example.com\",\"password\":\"password123\"}'"
```

Expected: first call prints `200`; second prints a JSON body with `user` and `token`.

- [ ] **Step 4: Run the full test suite one more time (still SQLite, fast) as a final regression check**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php/projects/my-wallet && php artisan test"
```

Expected: PASS, every test green.

- [ ] **Step 5: Tear down**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && docker compose down"
```

- [ ] **Step 6: Push**

```bash
wsl.exe -d Ubuntu-24.04 -- bash -lc "cd /home/nataniel/teste-dev-php && git -c safe.directory='*' push origin master"
```
