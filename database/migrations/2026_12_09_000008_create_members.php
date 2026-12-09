<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_application_id')->unique()->constrained()->restrictOnDelete();
            $table->string('member_number', 64)->unique();
            $table->string('status', 24)->default('approved');
            $table->timestamps();
        });

        DB::table('members')->insertUsing(
            ['society_id', 'membership_application_id', 'member_number', 'status', 'created_at', 'updated_at'],
            DB::table('membership_applications as application')
                ->join('membership_application_events as event', 'event.membership_application_id', '=', 'application.id')
                ->where('application.status', 'approved')->where('event.to_status', 'approved')
                ->selectRaw("application.society_id, application.id, CONCAT('KPS-', application.id), 'approved', event.occurred_at, event.occurred_at"),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
