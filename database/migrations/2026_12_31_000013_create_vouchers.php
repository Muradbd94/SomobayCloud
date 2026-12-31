<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number');
            $table->unique(['society_id', 'year']);
        });

        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('voucher_number', 32)->nullable();
            $table->enum('kind', ['payment', 'receipt', 'contra']);
            $table->date('effective_on');
            // Payment: debit counter account, credit cash. Receipt: debit cash, credit counter account.
            // Contra: debit counter (destination) cash account, credit source cash account.
            $table->foreignId('counter_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('investment_project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('party')->nullable();
            $table->string('description');
            $table->string('document_reference')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->unique(['society_id', 'voucher_number']);
            $table->index(['society_id', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('voucher_counters');
    }
};
