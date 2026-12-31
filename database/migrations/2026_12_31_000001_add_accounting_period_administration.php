<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_periods', function (Blueprint $table): void {
            $table->foreignId('reopen_requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reopen_reason')->nullable();
            $table->timestamp('reopen_requested_at')->nullable();
        });

        // Append-only history of period status changes and reopen decisions.
        Schema::create('accounting_period_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accounting_period_id')->constrained()->restrictOnDelete();
            $table->enum('action', ['opened', 'review', 'returned', 'closed', 'locked', 'reopen_requested', 'reopen_approved', 'reopen_rejected']);
            $table->enum('from_status', ['open', 'review', 'closed', 'locked'])->nullable();
            $table->enum('to_status', ['open', 'review', 'closed', 'locked']);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['accounting_period_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_period_events');
        Schema::table('accounting_periods', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reopen_requested_by');
            $table->dropColumn(['reopen_reason', 'reopen_requested_at']);
        });
    }
};
