<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->date('contribution_start_month')->nullable()->after('status');
        });

        // Members activated before this column existed start contributing from their admission month.
        DB::table('members')->join('receipts', 'receipts.id', '=', 'members.admission_receipt_id')
            ->whereNull('members.contribution_start_month')
            ->update(['members.contribution_start_month' => DB::raw("DATE_FORMAT(receipts.effective_on, '%Y-%m-01')")]);

        // Monthly obligations are records of what is owed. They create no journal entry or revenue.
        Schema::create('contribution_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->date('period');
            $table->date('due_on');
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedSmallInteger('share_basis_points');
            $table->foreignId('contribution_policy_version_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['member_id', 'period']);
            $table->index(['society_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_obligations');
        Schema::table('members', function (Blueprint $table): void {
            $table->dropColumn('contribution_start_month');
        });
    }
};
