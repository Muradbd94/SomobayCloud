<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_projects', function (Blueprint $table): void {
            $table->foreignId('registered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('registered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('investment_projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('registered_by');
            $table->dropColumn('registered_at');
        });
    }
};
