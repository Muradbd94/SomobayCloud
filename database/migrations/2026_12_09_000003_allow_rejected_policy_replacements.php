<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_policy_versions', function (Blueprint $table) {
            $table->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
        });

        DB::statement('ALTER TABLE contribution_policy_versions
            ADD COLUMN reserved_effective_from DATE GENERATED ALWAYS AS
                (CASE WHEN rejected_at IS NULL THEN effective_from ELSE NULL END) STORED,
            ADD UNIQUE INDEX contribution_policy_reserved_month_unique (society_id, reserved_effective_from),
            ADD INDEX contribution_policy_effective_history_index (society_id, effective_from, id),
            DROP INDEX contribution_policy_versions_society_id_effective_from_unique');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE contribution_policy_versions
            ADD UNIQUE INDEX contribution_policy_versions_society_id_effective_from_unique (society_id, effective_from),
            DROP INDEX contribution_policy_reserved_month_unique,
            DROP INDEX contribution_policy_effective_history_index,
            DROP COLUMN reserved_effective_from');

        Schema::table('contribution_policy_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejected_at', 'rejection_reason']);
        });
    }
};
