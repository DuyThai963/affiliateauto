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
        Schema::create('video_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('channels')->onDelete('cascade');
            $table->string('title', 150);
            $table->unsignedSmallInteger('total_episodes')->default(5);
            $table->unsignedSmallInteger('episode_duration_seconds')->default(60);
            $table->text('story_premise');
            $table->text('character_bible')->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();
        });

        Schema::table('video_tasks', function (Blueprint $table) {
            $table->foreignId('series_id')->nullable()->after('product_id')->constrained('video_series')->nullOnDelete();
            $table->unsignedSmallInteger('episode_number')->nullable()->after('series_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('video_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('series_id');
            $table->dropColumn('episode_number');
        });

        Schema::dropIfExists('video_series');
    }
};
