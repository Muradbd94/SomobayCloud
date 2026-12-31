<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-society yearly counters, locked when a number is issued.
        Schema::create('receipt_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number');
            $table->unique(['society_id', 'year']);
        });

        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('receipt_number', 32);
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->enum('category', ['admission']);
            $table->unsignedBigInteger('amount_paisa');
            $table->enum('method', ['cash', 'bank', 'bkash', 'nagad', 'other']);
            $table->string('payment_reference')->nullable();
            $table->foreignId('cash_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->unique(['society_id', 'receipt_number']);
            $table->unique(['society_id', 'idempotency_key']);
            $table->index(['member_id', 'effective_on']);
        });

        Schema::create('share_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['subscription']);
            $table->unsignedInteger('units');
            $table->unsignedBigInteger('unit_paisa');
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('receipt_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('effective_on');
            $table->timestamp('created_at');
            $table->index(['member_id', 'effective_on']);
        });

        Schema::table('members', function (Blueprint $table): void {
            // At most one admission receipt per member.
            $table->foreignId('admission_receipt_id')->nullable()->unique()->constrained('receipts')->restrictOnDelete();
        });

        Schema::create('member_status_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['member_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_status_events');
        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('admission_receipt_id');
        });
        Schema::dropIfExists('share_transactions');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('receipt_counters');
    }
};
