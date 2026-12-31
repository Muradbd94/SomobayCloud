<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE receipts MODIFY category ENUM('admission', 'contribution') NOT NULL");
        DB::statement("ALTER TABLE share_transactions MODIFY kind ENUM('subscription', 'contribution') NOT NULL");
        Schema::table('share_transactions', function (Blueprint $table): void {
            // Contribution amounts are recorded in paisa; conversion to share units awaits an approved rounding rule.
            $table->unsignedInteger('units')->nullable()->change();
            $table->unsignedBigInteger('unit_paisa')->nullable()->change();
        });

        // Applications of money to obligations, from a receipt or from a member's advance.
        Schema::create('contribution_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_obligation_id')->constrained()->restrictOnDelete();
            $table->enum('source', ['receipt', 'advance']);
            $table->foreignId('receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('share_paisa');
            $table->unsignedBigInteger('savings_paisa');
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['contribution_obligation_id']);
            $table->index(['member_id', 'id']);
        });

        Schema::create('savings_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['deposit']);
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->timestamp('created_at');
            $table->index(['member_id', 'effective_on']);
        });

        // Signed movements: positive when money is held as an advance, negative when applied to obligations.
        Schema::create('member_advance_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->timestamp('created_at');
            $table->index(['member_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_advance_movements');
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('contribution_allocations');
        DB::table('share_transactions')->where('kind', 'contribution')->delete();
        Schema::table('share_transactions', function (Blueprint $table): void {
            $table->unsignedInteger('units')->nullable(false)->change();
            $table->unsignedBigInteger('unit_paisa')->nullable(false)->change();
        });
        DB::statement("ALTER TABLE share_transactions MODIFY kind ENUM('subscription') NOT NULL");
        DB::statement("ALTER TABLE receipts MODIFY category ENUM('admission') NOT NULL");
    }
};
