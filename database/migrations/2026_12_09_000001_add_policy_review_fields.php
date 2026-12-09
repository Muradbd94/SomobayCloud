<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_policy_versions', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('share_unit_paisa')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contribution_policy_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropColumn('share_unit_paisa');
        });
    }
};
