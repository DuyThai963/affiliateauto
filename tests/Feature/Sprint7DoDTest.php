<?php

namespace Tests\Feature;

use App\Core\Contracts\NotificationBotInterface;
use App\Jobs\GenerateScriptJob;
use App\Livewire\Channels\ChannelFormModal;
use App\Models\Channel;
use App\Models\Product;
use App\Models\SystemSetting;
use App\Models\VideoTask;
use App\Services\GoogleSheetBridgeService;
use App\Services\ScriptPromptBuilder;
use App\Services\TelegramCommandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class Sprint7DoDTest extends TestCase
{
    use RefreshDatabase;

    protected GoogleSheetBridgeService $sheetBridgeService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sheetBridgeService = app(GoogleSheetBridgeService::class);
        $this->sheetBridgeService->clearMockQueue();
    }

    protected function tearDown(): void
    {
        $this->sheetBridgeService->clearMockQueue();
        parent::tearDown();
    }

    /**
     * DoD 1: Migration và Eloquent Model Channels & VideoTasks hỗ trợ đầy đủ các trường mới.
     */
    public function test_dod_1_database_schema_and_models_have_sprint7_fields(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@science_channel',
            'type' => 'growth',
            'content_stream' => 'science',
            'custom_prompt_directive' => 'Giải thích hiện tượng bằng giọng văn kỳ thú',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/science_profile',
            'daily_post_limit' => 5,
            'min_interval_minutes' => 120,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('channels', [
            'id' => $channel->id,
            'content_stream' => 'science',
            'custom_prompt_directive' => 'Giải thích hiện tượng bằng giọng văn kỳ thú',
            'render_driver' => 'muse_sheet_bridge',
        ]);

        $videoTask = VideoTask::query()->create([
            'channel_id' => $channel->id,
            'task_type' => 'growth_reup_clone',
            'title' => 'Bí ẩn hố đen vũ trụ',
            'status' => 'pending',
            'current_step' => 'Khởi tạo',
            'progress' => 0,
            'external_video_id' => 'muse_vid_9999',
            'video_summary' => 'Tóm tắt bí ẩn hố đen trong 60 giây',
        ]);

        $this->assertDatabaseHas('video_tasks', [
            'id' => $videoTask->id,
            'external_video_id' => 'muse_vid_9999',
            'video_summary' => 'Tóm tắt bí ẩn hố đen trong 60 giây',
        ]);
    }

    /**
     * DoD 2: ScriptPromptBuilder khóa mạch nội dung (content_stream) và sinh prompt 60s (6 cảnh x 10s).
     */
    public function test_dod_2_script_prompt_builder_locks_niche_and_builds_60s_6_scenes_prompt(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@universe_voyager',
            'type' => 'growth',
            'content_stream' => 'universe',
            'custom_prompt_directive' => 'Phong cách điện ảnh khoa học viễn tưởng, không gian tối huyền ảo',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/universe_profile',
            'status' => 'active',
        ]);

        $promptBuilder = app(ScriptPromptBuilder::class);
        $prompt = $promptBuilder->buildPrompt($channel);

        // Kiểm tra prompt chứa cấu trúc 60s và đúng 6 phân cảnh x 10s
        $this->assertStringContainsString('60 GIÂY', $prompt);
        $this->assertStringContainsString('6 PHÂN CẢNH', $prompt);
        $this->assertStringContainsString('Cảnh 1 (0 - 10s)', $prompt);
        $this->assertStringContainsString('Cảnh 2 (10 - 20s)', $prompt);
        $this->assertStringContainsString('Cảnh 3 (20 - 30s)', $prompt);
        $this->assertStringContainsString('Cảnh 4 (30 - 40s)', $prompt);
        $this->assertStringContainsString('Cảnh 5 (40 - 50s)', $prompt);
        $this->assertStringContainsString('Cảnh 6 (50 - 60s)', $prompt);

        // Kiểm tra mạch nội dung khóa cứng và chỉ thị của kênh
        $this->assertStringContainsString('universe', $prompt);
        $this->assertStringContainsString('Phong cách điện ảnh khoa học viễn tưởng', $prompt);

        // Chạy GenerateScriptJob và xác thực lưu trữ cấu trúc kịch bản
        $videoTask = VideoTask::query()->create([
            'channel_id' => $channel->id,
            'task_type' => 'growth_reup_clone',
            'status' => 'pending',
            'current_step' => 'Khởi tạo',
            'progress' => 0,
        ]);

        GenerateScriptJob::dispatchSync($videoTask->id);

        $refreshedTask = $videoTask->fresh();
        $this->assertEquals('assets_ready', $refreshedTask->status);
        $this->assertNotEmpty($refreshedTask->video_summary);
        $this->assertIsArray($refreshedTask->script_data['visual_prompts']);
        $this->assertCount(6, $refreshedTask->script_data['visual_prompts']);
    }

    /**
     * DoD 3: GoogleSheetBridgeService đẩy task lên Sheet Queue (READY_FOR_MUSE).
     */
    public function test_dod_3_google_sheet_bridge_pushes_task_to_queue(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@spirituality_hub',
            'type' => 'growth',
            'content_stream' => 'spirituality',
            'custom_prompt_directive' => 'Tĩnh lặng, âm hưởng thiền định và chữa lành',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/spirituality_profile',
            'status' => 'active',
        ]);

        $videoTask = VideoTask::query()->create([
            'channel_id' => $channel->id,
            'task_type' => 'growth_reup_clone',
            'title' => 'Chữa lành tâm thức 60 giây',
            'status' => 'assets_ready',
            'current_step' => 'Kịch bản sẵn sàng',
            'progress' => 25,
            'video_summary' => 'Học cách buông bỏ và sống an nhiên trong hiện tại',
            'script_data' => [
                'voice_script' => 'Lời thoại 60s đầy đủ...',
                'hook_text' => 'Dừng lại 3 giây và hít thở thật sâu...',
                'visual_prompts' => [
                    ['start_sec' => 0, 'end_sec' => 10, 'visual_query' => 'Cảnh bình minh', 'voice_segment' => 'Hít thở'],
                    ['start_sec' => 10, 'end_sec' => 20, 'visual_query' => 'Cảnh thiền định', 'voice_segment' => 'Bình an'],
                ],
            ],
        ]);

        $success = $this->sheetBridgeService->pushTaskToSheet($videoTask);
        $this->assertTrue($success);

        $rows = $this->sheetBridgeService->readAllMockRows();
        $this->assertCount(1, $rows);

        $firstRow = $rows[0];
        $this->assertEquals($videoTask->id, $firstRow['task_id']);
        $this->assertEquals('@spirituality_hub', $firstRow['channel_name']);
        $this->assertEquals('growth', $firstRow['channel_type']);
        $this->assertEquals('spirituality', $firstRow['niche_topic']);
        $this->assertEquals('Học cách buông bỏ và sống an nhiên trong hiện tại', $firstRow['video_summary']);
        $this->assertEquals('READY_FOR_MUSE', $firstRow['status']);
        $this->assertStringContainsString('TIÊU ĐỀ: Chữa lành tâm thức 60 giây', $firstRow['full_prompt_60s']);
    }

    /**
     * DoD 4: GoogleSheetBridgeService quét tác vụ MUSE_DONE, kéo về kho đệm, backup kho 5TB.
     */
    public function test_dod_4_google_sheet_bridge_syncs_completed_tasks_to_5tb_vault(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@med_health_daily',
            'type' => 'growth',
            'content_stream' => 'medical_health',
            'render_driver' => 'muse_sheet_bridge',
            'operation_mode' => 'auto_pilot',
            'browser_profile_path' => 'storage/app/browser_profiles/med_profile',
            'status' => 'active',
        ]);

        $videoTask = VideoTask::query()->create([
            'channel_id' => $channel->id,
            'task_type' => 'growth_reup_clone',
            'title' => 'Cảnh báo 3 thói quen hủy hoại dạ dày',
            'status' => 'assets_ready',
            'current_step' => 'Chờ MuseAI tạo video',
            'progress' => 30,
        ]);

        // Đẩy task lên Sheet
        $this->sheetBridgeService->pushTaskToSheet($videoTask);

        // Giả lập MuseAI đã xử lý xong và ghi kết quả MUSE_DONE kèm ID video vào Sheet
        $rows = $this->sheetBridgeService->readAllMockRows();
        $rows[0]['status'] = 'MUSE_DONE';
        $rows[0]['muse_video_id'] = 'muse_generated_888';
        $rows[0]['muse_video_url'] = 'https://museai.mock/videos/888.mp4';
        $this->sheetBridgeService->saveMockRows($rows);

        // Chạy đồng bộ từ Sheet
        $syncedCount = $this->sheetBridgeService->syncCompletedTasksFromSheet();
        $this->assertEquals(1, $syncedCount);

        // Xác thực VideoTask trong DB đã chuyển sang ready_in_vault
        $refreshedTask = $videoTask->fresh();
        $this->assertEquals('ready_in_vault', $refreshedTask->status);
        $this->assertEquals(100, $refreshedTask->progress);
        $this->assertEquals('muse_generated_888', $refreshedTask->external_video_id);
        $this->assertFileExists($refreshedTask->video_path);

        // Xác thực video đã được sao lưu vào thư mục kho 5TB
        $cloudVaultBase = app(\App\Services\CloudStorageSyncService::class)->getCloudVaultPath();
        $expected5tbFile = $cloudVaultBase . DIRECTORY_SEPARATOR . 'muse_5tb' . DIRECTORY_SEPARATOR . '_med_health_daily' . DIRECTORY_SEPARATOR . "muse_video_{$videoTask->id}.mp4";
        $this->assertFileExists($expected5tbFile);

        // Xác thực Sheet row đã chuyển sang SYNCED_5TB và ghi nhận đường dẫn kho 5TB
        $updatedRows = $this->sheetBridgeService->readAllMockRows();
        $this->assertEquals('SYNCED_5TB', $updatedRows[0]['status']);
        $this->assertEquals($expected5tbFile, $updatedRows[0]['drive_5tb_path']);
    }

    /**
     * DoD 5: Command app:sync-google-sheet-muse thực thi đồng bộ định kỳ thành công.
     */
    public function test_dod_5_sync_command_runs_successfully(): void
    {
        $exitCode = Artisan::call('app:sync-google-sheet-muse');
        $this->assertEquals(0, $exitCode);
        $output = Artisan::output();
        $this->assertStringContainsString('Bắt đầu quét Google Sheet', $output);
    }

    /**
     * DoD 6: Telegram Bot nâng cấp hỗ trợ các lệnh /niche, /prompt, /sync_sheet, /muse_done.
     */
    public function test_dod_6_telegram_commands_for_sprint7(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@bot_control_channel',
            'type' => 'growth',
            'content_stream' => 'product_sales',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/bot_profile',
            'status' => 'active',
        ]);

        $adminChatId = (string) env('TELEGRAM_ADMIN_CHAT_ID', '123456789');

        $mockBot = $this->createMock(NotificationBotInterface::class);
        $telegramService = new TelegramCommandService(
            $mockBot,
            app(\App\Services\HumanLikeSchedulerService::class),
            $this->sheetBridgeService,
            app(ScriptPromptBuilder::class),
            app(\App\Core\Contracts\LlmDriverInterface::class)
        );

        // 1. Test lệnh /niche
        $mockBot->expects($this->atLeastOnce())
            ->method('sendMessage')
            ->willReturnCallback(function (string $chatId, string $message) {
                return true;
            });

        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => "/niche {$channel->id} universe Khám phá hố đen và các thiên hà xa xôi",
            ],
        ]);

        $channel->refresh();
        $this->assertEquals('universe', $channel->content_stream);
        $this->assertEquals('Khám phá hố đen và các thiên hà xa xôi', $channel->custom_prompt_directive);

        // 2. Test lệnh /prompt {channel_id} 1
        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => "/prompt {$channel->id} 1",
            ],
        ]);

        $createdTask = VideoTask::query()->where('channel_id', $channel->id)->latest('id')->first();
        $this->assertNotNull($createdTask);
        $this->assertEquals('assets_ready', $createdTask->status);

        // Hàng đợi mock sheet phải có task này
        $mockRows = $this->sheetBridgeService->readAllMockRows();
        $this->assertNotEmpty($mockRows);
        $lastRow = end($mockRows);
        $this->assertEquals($createdTask->id, $lastRow['task_id']);
        $this->assertEquals('READY_FOR_MUSE', $lastRow['status']);

        // 3. Test lệnh /muse_done {task_id} {video_url_or_id}
        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => "/muse_done {$createdTask->id} muse_video_done_777",
            ],
        ]);

        $createdTask->refresh();
        $this->assertEquals('ready_in_vault', $createdTask->status);
        $this->assertEquals('muse_video_done_777', $createdTask->external_video_id);
        $this->assertFileExists($createdTask->video_path);

        // 4. Test lệnh /sync_sheet
        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => '/sync_sheet',
            ],
        ]);
    }

    /**
     * DoD 7: ChannelFormModal Livewire Component lưu trữ thành công các cấu hình mới của Kênh.
     */
    public function test_dod_7_channel_form_modal_saves_sprint7_fields(): void
    {
        Livewire::test(ChannelFormModal::class)
            ->call('openModal')
            ->set('platform', 'tiktok')
            ->set('channel_name', '@livewire_channel')
            ->set('type', 'growth')
            ->set('content_stream', 'spirituality')
            ->set('custom_prompt_directive', 'Chỉ thị tâm linh an yên')
            ->set('render_driver', 'muse_sheet_bridge')
            ->set('browser_profile_path', 'storage/app/browser_profiles/livewire_prof')
            ->set('daily_post_limit', 5)
            ->set('min_interval_minutes', 150)
            ->set('status', 'active')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('isOpen', false);

        $this->assertDatabaseHas('channels', [
            'channel_name' => '@livewire_channel',
            'content_stream' => 'spirituality',
            'custom_prompt_directive' => 'Chỉ thị tâm linh an yên',
            'render_driver' => 'muse_sheet_bridge',
        ]);
    }
}
