<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_accounts', function (Blueprint $table): void {
            $table->string('name_en')->nullable()->after('name');
        });

        Schema::create('ledger_chart_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('evidence_reference');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['society_id', 'reviewed_at']);
        });

        Schema::create('ledger_chart_proposal_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_chart_proposal_id')->constrained()->restrictOnDelete();
            $table->enum('action', ['create', 'rename', 'deactivate', 'reactivate']);
            $table->foreignId('ledger_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable();
            $table->string('name')->nullable();
            $table->string('name_en')->nullable();
            $table->enum('type', ['asset', 'liability', 'equity', 'income', 'expense'])->nullable();
            $table->boolean('enforce_nonnegative_balance')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_chart_proposal_items');
        Schema::dropIfExists('ledger_chart_proposals');
        Schema::table('ledger_accounts', function (Blueprint $table): void {
            $table->dropColumn('name_en');
        });
    }
};
