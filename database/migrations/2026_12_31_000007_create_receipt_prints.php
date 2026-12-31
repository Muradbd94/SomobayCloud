<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every print is recorded; later copies are marked as duplicates on the page.
        Schema::create('receipt_prints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('copy_number');
            $table->string('paper', 8);
            $table->foreignId('printed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('printed_at');
            $table->unique(['receipt_id', 'copy_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_prints');
    }
};
