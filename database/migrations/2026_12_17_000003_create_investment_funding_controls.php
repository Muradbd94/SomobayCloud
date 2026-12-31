<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_funding_controls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('investment_proposals')->restrictOnDelete();
            $table->date('effective_on');
            $table->unsignedBigInteger('restricted_paisa');
            $table->unsignedBigInteger('committed_paisa');
            $table->string('evidence_reference');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('approved')->nullable();
            $table->string('decision_reference')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['society_id', 'cash_account_id', 'effective_on'], 'funding_controls_cash_date_index');
            $table->index(['society_id', 'proposal_id', 'effective_on'], 'funding_controls_proposal_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_funding_controls');
    }
};
