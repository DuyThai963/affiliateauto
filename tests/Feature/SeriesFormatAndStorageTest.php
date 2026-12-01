<?php

namespace Tests\Feature;

use App\Jobs\GenerateScriptJob;
use App\Models\Channel;
use App\Models\VideoSeries;
use App\Models\VideoTask;
use App\Services\CloudStorageSyncService;
use App\Services\GoogleSheetBridgeService;
use App\Services\ScriptPromptBuilder;
use App\Services\SubtitleGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SeriesFormatAndStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_produce_buffer_content_skips_channel_with_active_incomplete_series(): void
    {
        Queue::fake();

        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@series_guard_test',
            'type' => 'growth',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/test_series_guard',
            'status' => 'active',
        ]);

        $series = VideoSeries::query()->create([
            'channel_id' => $channel->id,
            'title' => 'Series Test 5 Tập',
            'total_episodes' => 5,
            'episode_duration_seconds' => 60,
            'story_premise' => 'Kịch bản kiểm tra bảo vệ mạch series',
            'status' => 'active',
        ]);

        VideoTask::query()->create([
            'channel_id' => $channel->id,
            'series_id' => $series->id,
            'episode_number' => 1,
            'task_type' => 'growth_reup_clone',
            'status' => 'assets_ready',
        ]);

        $this->artisan('app:produce-buffer-content', ['--channel-id' => $channel->id])
            ->assertExitCode(0);

        Queue::assertNotPushed(GenerateScriptJob::class);
        $this->assertSame(1, VideoTask::query()->where('channel_id', $channel->id)->count());
    }

    public function test_channel_resolves_video_format_by_platform_and_override(): void
    {
        $tiktokChannel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@tt_format',
            'type' => 'growth',
            'browser_profile_path' => 'storage/app/browser_profiles/test_tt',
            'status' => 'active',
        ]);
        $shopeeChannel = Channel::query()->create([
            'platform' => 'shopee',
            'channel_name' => '@sp_format',
            'type' => 'affiliate',
            'browser_profile_path' => 'storage/app/browser_profiles/test_sp',
            'status' => 'active',
        ]);
        $youtubeChannel = Channel::make([
            'platform' => 'youtube',
            'channel_name' => '@yt_format',
            'type' => 'growth',
            'browser_profile_path' => 'storage/app/browser_profiles/test_yt',
            'status' => 'active',
        ]);
        $ytShortsChannel = Channel::make([
            'platform' => 'youtube',
            'channel_name' => '@yt_shorts',
            'type' => 'growth',
            'video_format' => '9:16',
            'browser_profile_path' => 'storage/app/browser_profiles/test_yts',
            'status' => 'active',
        ]);

        $this->assertSame('9:16', $tiktokChannel->resolveVideoFormatSpec()['ratio']);
        $this->assertSame('1080x1920', $tiktokChannel->resolveVideoFormatSpec()['resolution']);

        $this->assertSame('9:16', $shopeeChannel->resolveVideoFormatSpec()['ratio']);

        $this->assertSame('16:9', $youtubeChannel->resolveVideoFormatSpec()['ratio']);
        $this->assertSame('1920x1080', $youtubeChannel->resolveVideoFormatSpec()['resolution']);

        $this->assertSame('9:16', $ytShortsChannel->resolveVideoFormatSpec()['ratio']);
        $this->assertSame('1080x1920', $ytShortsChannel->resolveVideoFormatSpec()['resolution']);
    }

    public function test_prompt_builder_and_sheet_bridge_include_video_format(): void
    {
        $landscapeChannel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@yt_muse',
            'type' => 'growth',
            'content_stream' => 'universe',
            'render_driver' => 'muse_sheet_bridge',
            'video_format' => '16:9',
            'browser_profile_path' => 'storage/app/browser_profiles/test_yt_muse',
            'status' => 'active',
        ]);

        $promptBuilder = app(ScriptPromptBuilder::class);
        $prompt = $promptBuilder->buildMuse60sPrompt($landscapeChannel);

        $this->assertStringContainsString('16:9 (Ngang 1920x1080 - YouTube)', $prompt);

        $task = VideoTask::query()->create([
            'channel_id' => $landscapeChannel->id,
            'task_type' => 'growth_reup_clone',
            'title' => 'Khám phá Hố Đen 16:9',
            'video_summary' => 'Video chuẩn ngang cho YouTube',
            'script_data' => [
                'hook_text' => 'Bí ẩn vũ trụ',
                'voice_script' => 'Lời thoại mẫu 60s',
                'visual_prompts' => [],
            ],
            'status' => 'assets_ready',
        ]);

        $bridge = app(GoogleSheetBridgeService::class);
        $bridge->clearMockQueue();
        $this->assertTrue($bridge->pushTaskToSheet($task));

        $rows = $bridge->readAllMockRows();
        $this->assertCount(1, $rows);
        $this->assertSame('16:9', $rows[0]['video_format']);
        $this->assertStringContainsString('ĐỊNH DẠNG: 16:9 (Ngang 1920x1080 - YouTube)', $rows[0]['full_prompt_60s']);
        $bridge->clearMockQueue();
    }

    public function test_subtitle_generator_supports_landscape_16_9_and_portrait_9_16(): void
    {
        $tempDir = storage_path('app/temp_test_subs');
        File::ensureDirectoryExists($tempDir);

        $dummyAudio = $tempDir . DIRECTORY_SEPARATOR . 'dummy.mp3';
        File::put($dummyAudio, 'dummy');

        $service = app(SubtitleGeneratorService::class);

        $sub169 = $tempDir . DIRECTORY_SEPARATOR . 'sub_16_9.ass';
        $service->generateAssSubtitle('Xin chào YouTube chuẩn ngang.', $dummyAudio, $sub169, 'HOOK', '1920x1080');
        $content169 = File::get($sub169);

        $this->assertStringContainsString('PlayResX: 1920', $content169);
        $this->assertStringContainsString('PlayResY: 1080', $content169);

        $sub916 = $tempDir . DIRECTORY_SEPARATOR . 'sub_9_16.ass';
        $service->generateAssSubtitle('Xin chào TikTok chuẩn dọc.', $dummyAudio, $sub916, 'HOOK', '1080x1920');
        $content916 = File::get($sub916);

        $this->assertStringContainsString('PlayResX: 1080', $content916);
        $this->assertStringContainsString('PlayResY: 1920', $content916);

        File::deleteDirectory($tempDir);
    }

    public function test_cloud_storage_backup_muse_video_uploads_to_gdrive_api_when_configured(): void
    {
        $prevDriver = env('CLOUD_STORAGE_DRIVER');
        $prevId = env('GOOGLE_DRIVE_CLIENT_ID');
        $prevSecret = env('GOOGLE_DRIVE_CLIENT_SECRET');
        $prevRefresh = env('GOOGLE_DRIVE_REFRESH_TOKEN');

        putenv('CLOUD_STORAGE_DRIVER=gdrive_api');
        $_ENV['CLOUD_STORAGE_DRIVER'] = 'gdrive_api';
        $_SERVER['CLOUD_STORAGE_DRIVER'] = 'gdrive_api';
        putenv('GOOGLE_DRIVE_CLIENT_ID=cid');
        putenv('GOOGLE_DRIVE_CLIENT_SECRET=csec');
        putenv('GOOGLE_DRIVE_REFRESH_TOKEN=rtok');

        try {
            Http::fake([
                'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok_123'], 200),
                'www.googleapis.com/drive/v3/files*' => Http::response(['files' => [['id' => 'folder_muse']]], 200),
                'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'drive_file_999', 'size' => '1024'], 200),
            ]);

            $channel = Channel::query()->create([
                'platform' => 'tiktok',
                'channel_name' => '@gdrive_test',
                'type' => 'growth',
                'browser_profile_path' => 'storage/app/browser_profiles/test_gdrive',
                'status' => 'active',
            ]);

            $task = VideoTask::query()->create([
                'channel_id' => $channel->id,
                'task_type' => 'growth_reup_clone',
                'status' => 'ready_in_vault',
            ]);

            $vaultDir = storage_path('app/buffer_vault');
            File::ensureDirectoryExists($vaultDir);
            $vaultPath = $vaultDir . DIRECTORY_SEPARATOR . "video_{$task->id}.mp4";
            File::put($vaultPath, 'fake-mp4-bytes');

            $service = app(CloudStorageSyncService::class);
            $resultPath = $service->backupMuseVideoToCloud($task, $vaultPath);

            $this->assertSame('https://drive.google.com/file/d/drive_file_999/view', $resultPath);
            $this->assertFileExists($vaultPath);

            File::delete($vaultPath);
        } finally {
            putenv('CLOUD_STORAGE_DRIVER=' . ($prevDriver ?: 'local'));
            $_ENV['CLOUD_STORAGE_DRIVER'] = $prevDriver ?: 'local';
            $_SERVER['CLOUD_STORAGE_DRIVER'] = $prevDriver ?: 'local';
            putenv('GOOGLE_DRIVE_CLIENT_ID=' . ($prevId ?: ''));
            putenv('GOOGLE_DRIVE_CLIENT_SECRET=' . ($prevSecret ?: ''));
            putenv('GOOGLE_DRIVE_REFRESH_TOKEN=' . ($prevRefresh ?: ''));
        }
    }
}
