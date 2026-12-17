<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_disbursements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investment_proposal_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('investment_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('policy_id')->constrained('investment_funding_policies')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('ledger_head_id')->nullable();
            $table->json('funding');
            $table->string('funding_reference');
            $table->string('decision_reference')->nullable();
            $table->string('payment_reference')->nullable();
            $table->unique(['cash_account_id', 'payment_reference'], 'disbursements_cash_payment_unique');
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_disbursements');
    }
};
