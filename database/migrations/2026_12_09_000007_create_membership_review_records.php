<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_application_id')->constrained(indexName: 'membership_documents_application_fk')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('membership_application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_application_id')->constrained(indexName: 'membership_events_application_fk')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->timestamp('occurred_at');
            $table->unique(['membership_application_id', 'to_status'], 'membership_application_transition_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_application_events');
        Schema::dropIfExists('membership_application_documents');
    }
};
