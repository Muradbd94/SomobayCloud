<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('societies', function (Blueprint $table) {
            $table->unsignedBigInteger('profile_revision')->default(0);
            $table->string('address_bn', 500)->nullable();
            $table->string('address_en', 500)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->unsignedTinyInteger('fiscal_start_month')->default(1);
            $table->unsignedTinyInteger('fiscal_start_day')->default(1);
        });

        Schema::create('society_profile_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('base_revision');
            $table->json('profile');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('approved')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('society_profile_reviews');
        Schema::table('societies', function (Blueprint $table) {
            $table->dropColumn(['profile_revision', 'address_bn', 'address_en', 'contact_email', 'contact_phone', 'fiscal_start_month', 'fiscal_start_day']);
        });
    }
};
