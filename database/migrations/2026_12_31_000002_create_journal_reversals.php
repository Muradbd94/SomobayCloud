<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            // Unique: an entry can be reversed at most once.
            $table->foreignId('reverses_journal_entry_id')->nullable()->unique()->after('investment_project_id')
                ->constrained('journal_entries')->restrictOnDelete();
        });

        Schema::create('journal_reversal_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reversal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->index(['society_id', 'journal_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_reversal_requests');
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reverses_journal_entry_id');
        });
    }
};
