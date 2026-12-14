<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('investment_funding_policies')) {
            Schema::create('investment_funding_policies', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('society_id')->constrained()->restrictOnDelete();
                $table->date('effective_on');
                $table->unsignedBigInteger('liquidity_reserve_paisa');
                $table->unsignedSmallInteger('concentration_basis_points');
                $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('submitted_at');
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->boolean('approved')->nullable();
                $table->string('decision_reference')->nullable();
            });
        }

        if (! Schema::hasIndex('investment_funding_policies', 'funding_policies_effective_index')) {
            Schema::table('investment_funding_policies', function (Blueprint $table): void {
                $table->index(['society_id', 'approved', 'effective_on'], 'funding_policies_effective_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_funding_policies');
    }
};
