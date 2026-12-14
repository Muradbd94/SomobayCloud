<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investment_project_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('budget_paisa');
            $table->text('risk_summary');
            $table->string('resolution_reference')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['investment_project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_proposals');
    }
};
