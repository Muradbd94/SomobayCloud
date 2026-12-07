<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('societies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name_bn');
            $table->string('name_en');
            $table->string('registration_number')->nullable();
            $table->string('registration_evidence_path')->nullable();
            $table->timestamp('registration_verified_at')->nullable();
            $table->foreignId('registration_verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('society_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('activity', 32);
            $table->string('evidence_path');
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['society_id', 'activity', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('society_authorizations');
        Schema::dropIfExists('societies');
    }
};
