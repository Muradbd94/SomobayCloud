<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', fn (Blueprint $table) => $table->unsignedBigInteger('nominee_revision')->default(0));
        Schema::create('nominee_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('base_revision');
            $table->unsignedBigInteger('approved_revision')->nullable();
            $table->json('nominees');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('approved')->nullable();
            $table->timestamps();
            $table->unique(['member_id', 'approved_revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nominee_proposals');
        Schema::table('members', fn (Blueprint $table) => $table->dropColumn('nominee_revision'));
    }
};
