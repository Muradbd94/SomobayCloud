<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->string('name_bn');
            $table->string('name_en')->nullable();
            $table->string('mobile', 11);
            $table->string('email')->nullable();
            $table->date('date_of_birth');
            $table->text('national_id');
            $table->char('national_id_digest', 64);
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->unique(['society_id', 'national_id_digest'], 'membership_applications_identity_unique');
            $table->index(['society_id', 'mobile']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_applications');
    }
};
