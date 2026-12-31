<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('file_name');
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('valid_count');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->boolean('approved')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision_reference')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('created_count')->default(0);
        });

        Schema::create('member_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_import_batch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('name_bn')->nullable();
            $table->string('name_en')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            // The National ID is kept only encrypted, with a keyed digest for duplicate detection.
            $table->text('national_id')->nullable();
            $table->char('national_id_digest', 64)->nullable();
            $table->json('details')->nullable();
            $table->json('errors')->nullable();
            $table->foreignId('membership_application_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['member_import_batch_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_import_rows');
        Schema::dropIfExists('member_import_batches');
    }
};
