<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funding_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->date('statement_on');
            $table->string('statement_reference');
            $table->unsignedBigInteger('statement_paisa');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('approved')->nullable();
            $table->string('decision_reference')->nullable();
            $table->index(['ledger_account_id', 'statement_on'], 'funding_reconciliation_account_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funding_reconciliations');
    }
};
