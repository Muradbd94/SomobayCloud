<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE share_transactions MODIFY kind ENUM('subscription', 'contribution', 'dividend_conversion') NOT NULL");

        Schema::create('dividend_declarations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->date('record_date');
            $table->unsignedBigInteger('total_paisa');
            $table->foreignId('retained_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('payable_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('resolution_reference');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        Schema::create('dividend_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dividend_declaration_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['pay', 'convert']);
            // Cash account for payment, or the share capital account for conversion.
            $table->foreignId('target_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('total_paisa')->default(0);
            $table->string('reason');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        Schema::create('dividend_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dividend_declaration_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('share_basis_paisa');
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('dividend_settlement_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['dividend_declaration_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dividend_allocations');
        Schema::dropIfExists('dividend_settlements');
        Schema::dropIfExists('dividend_declarations');
        DB::table('share_transactions')->where('kind', 'dividend_conversion')->delete();
        DB::statement("ALTER TABLE share_transactions MODIFY kind ENUM('subscription', 'contribution') NOT NULL");
    }
};
