<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->unsignedBigInteger('monthly_amount_paisa')->default(100000);
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->unsignedSmallInteger('share_basis_points')->nullable();
            $table->string('approval_reference')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['society_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_policy_versions');
    }
};
