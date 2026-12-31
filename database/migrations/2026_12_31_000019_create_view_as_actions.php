<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every change made while acting as another account, attributed to the real administrator's session.
        Schema::create('view_as_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('view_as_session_id')->constrained()->restrictOnDelete();
            $table->string('method', 10);
            $table->string('route')->nullable();
            $table->string('path', 500);
            $table->unsignedSmallInteger('status');
            $table->timestamp('created_at');
            $table->index(['view_as_session_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('view_as_actions');
    }
};
