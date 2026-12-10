<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('societies', function (Blueprint $table): void {
            $table->string('favicon_path')->nullable();
            $table->string('touch_icon_path')->nullable();
            $table->string('landing_image_path')->nullable();
            $table->string('loader_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('societies', function (Blueprint $table): void {
            $table->dropColumn(['favicon_path', 'touch_icon_path', 'landing_image_path', 'loader_path']);
        });
    }
};
