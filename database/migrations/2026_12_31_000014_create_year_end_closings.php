<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            // Closing entries move a year's results to retained earnings; income statements exclude them.
            $table->boolean('is_closing')->default(false)->after('reverses_journal_entry_id');
        });

        Schema::create('year_end_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->date('fiscal_year_start');
            $table->date('fiscal_year_end');
            $table->foreignId('retained_earnings_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->index(['society_id', 'fiscal_year_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_end_closings');
        Schema::table('journal_entries', fn (Blueprint $table) => $table->dropColumn('is_closing'));
    }
};
