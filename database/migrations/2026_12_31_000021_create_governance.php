<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->enum('kind', ['general', 'special', 'executive']);
            $table->string('title');
            $table->dateTime('scheduled_at');
            $table->string('venue');
            $table->text('agenda');
            $table->text('minutes')->nullable();
            $table->enum('status', ['scheduled', 'held', 'cancelled'])->default('scheduled');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('minutes_recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['society_id', 'scheduled_at']);
        });

        Schema::create('meeting_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('recorded_at');
            $table->unique(['meeting_id', 'member_id']);
        });

        Schema::create('resolutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->restrictOnDelete();
            $table->string('number', 32)->unique();
            $table->text('text');
            $table->unsignedInteger('votes_for');
            $table->unsignedInteger('votes_against');
            $table->unsignedInteger('votes_abstain');
            $table->enum('outcome', ['passed', 'rejected']);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resolutions');
        Schema::dropIfExists('meeting_attendances');
        Schema::dropIfExists('meetings');
    }
};
