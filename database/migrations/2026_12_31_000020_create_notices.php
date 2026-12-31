<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->enum('category', ['general', 'meeting', 'contribution', 'investment', 'report', 'individual']);
            // Null member means every member; otherwise only that member sees it.
            $table->foreignId('member_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title_bn');
            $table->string('title_en')->nullable();
            $table->text('body_bn');
            $table->text('body_en')->nullable();
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->index(['society_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
