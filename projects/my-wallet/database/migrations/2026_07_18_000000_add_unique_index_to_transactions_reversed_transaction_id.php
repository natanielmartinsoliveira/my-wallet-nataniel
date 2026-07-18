<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Database-level backstop for the reversal-locking fix in ReverseTransaction:
        // a transaction can be the target of at most one reversal. NULL values (the
        // common case, since most transactions are never reversed) are unaffected —
        // both MySQL and SQLite allow multiple NULLs in a unique index.
        Schema::table('transactions', function (Blueprint $table) {
            $table->unique('reversed_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['reversed_transaction_id']);
        });
    }
};
