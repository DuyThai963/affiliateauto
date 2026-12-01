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
        Schema::table('channels', function (Blueprint $table) {
            $table->string('content_stream', 50)->default('product_sales')->after('type');
            $table->text('custom_prompt_directive')->nullable()->after('content_stream');
            $table->string('render_driver', 50)->default('ffmpeg')->after('custom_prompt_directive');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn(['content_stream', 'custom_prompt_directive', 'render_driver']);
        });
    }
};
