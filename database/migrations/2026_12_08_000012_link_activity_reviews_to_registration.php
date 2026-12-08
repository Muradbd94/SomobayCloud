<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_reviews', function (Blueprint $table) {
            $table->string('activity', 32)->nullable();
            $table->foreignId('registration_review_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('registration_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registration_review_id');
            $table->dropColumn('activity');
        });
    }
};
