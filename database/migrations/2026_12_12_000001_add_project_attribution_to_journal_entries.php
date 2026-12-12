<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->unique(['society_id', 'id']);
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('investment_project_id')->nullable();
            $table->foreign(['society_id', 'investment_project_id'], 'journal_entries_society_project_fk')
                ->references(['society_id', 'id'])->on('investment_projects')->restrictOnDelete();
            $table->index(['society_id', 'investment_project_id', 'effective_on'], 'journal_entries_project_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropForeign('journal_entries_society_project_fk');
            $table->dropIndex('journal_entries_project_date_index');
            $table->dropColumn('investment_project_id');
        });

        Schema::dropIfExists('investment_projects');
    }
};
