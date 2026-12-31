<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A collector hands cash to another officer. Confirmation posts an internal transfer, not revenue.
        Schema::create('cash_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('collector_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('from_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->date('handover_on');
            $table->string('note')->nullable();
            $table->timestamp('submitted_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->index(['society_id', 'collector_id', 'handover_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_handovers');
    }
};
