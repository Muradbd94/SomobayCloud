<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_undertakings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('template_reference', 100);
            $table->date('accepted_on');
            $table->string('path');
            $table->unsignedInteger('base_revision');
            $table->unsignedInteger('approved_revision')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['member_id', 'approved_revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_undertakings');
    }
};
