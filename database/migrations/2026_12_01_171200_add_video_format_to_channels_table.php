<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('channels', 'video_format')) {
            Schema::table('channels', function (Blueprint $table) {
                $table->string('video_format', 16)->nullable()->after('render_driver');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('channels', 'video_format')) {
            Schema::table('channels', function (Blueprint $table) {
                $table->dropColumn('video_format');
            });
        }
    }
};
