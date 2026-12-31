<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Subledger rows stay in place; a reversal marks them so balances and status calculations exclude them. */
    private const SUBLEDGERS = ['contribution_allocations', 'share_transactions', 'savings_transactions', 'member_advance_movements'];

    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table): void {
            $table->foreignId('reversal_journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
        });
        foreach (self::SUBLEDGERS as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('reversal_journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            });
        }

        Schema::create('receipt_reversal_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['society_id', 'reviewed_at']);
            $table->index(['receipt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_reversal_requests');
        foreach (self::SUBLEDGERS as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('reversal_journal_entry_id'));
        }
        Schema::table('receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reversal_journal_entry_id');
            $table->dropColumn('reversed_at');
        });
    }
};
