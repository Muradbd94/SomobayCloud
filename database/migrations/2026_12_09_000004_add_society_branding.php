<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('societies', function (Blueprint $table) {
            $table->string('logo_path')->nullable();
            $table->string('default_locale', 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('societies', fn (Blueprint $table) => $table->dropColumn(['logo_path', 'default_locale']));
    }
};
