<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('video_tasks', function (Blueprint $table) {
            $table->string('external_video_id', 150)->nullable()->after('video_path');
            $table->text('video_summary')->nullable()->after('external_video_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('video_tasks', function (Blueprint $table) {
            $table->dropColumn(['external_video_id', 'video_summary']);
        });
    }
};
