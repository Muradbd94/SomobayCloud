<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_principal_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investment_disbursement_id')->constrained(indexName: 'principal_movement_disbursement_fk')->restrictOnDelete();
            $table->foreignId('offset_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->enum('kind', ['recovery', 'impairment']);
            $table->date('effective_on');
            $table->unsignedBigInteger('amount_paisa');
            $table->string('evidence_reference');
            $table->string('decision_reference')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('posted_at')->nullable();
            $table->unique(['investment_disbursement_id', 'evidence_reference'], 'principal_movement_evidence_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_principal_movements');
    }
};
