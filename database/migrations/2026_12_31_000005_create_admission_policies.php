<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->unsignedBigInteger('admission_fee_paisa');
            $table->foreignId('fee_income_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedInteger('initial_share_units');
            $table->unsignedBigInteger('share_unit_paisa')->nullable();
            $table->foreignId('share_capital_account_id')->nullable()->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('resolution_reference');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['society_id', 'approved', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_policies');
    }
};
