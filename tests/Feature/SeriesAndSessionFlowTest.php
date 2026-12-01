<?php

namespace Tests\Feature;

use App\Core\Contracts\NotificationBotInterface;
use App\Livewire\Channels\ChannelFormModal;
use App\Livewire\Channels\ChannelIndex;
use App\Models\Channel;
use App\Models\Product;
use App\Models\VideoSeries;
use App\Models\VideoTask;
use App\Services\GoogleSheetBridgeService;
use App\Services\ScriptPromptBuilder;
use App\Services\SeriesGeneratorService;
use App\Services\SessionManagerService;
use App\Services\TelegramCommandService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class SeriesAndSessionFlowTest extends TestCase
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
     * Test 1: Portable Session JSON lưu vào DB, khôi phục khi container sạch đĩa, và ZIP bỏ qua thư mục Cache nặng.
     */
    public function test_portable_session_state_db_persistence_and_lightweight_zip(): void
    {
        $sessionManager = app(SessionManagerService::class);

        $profileRelPath = 'storage/app/browser_profiles/test_portable_session';
        $profileAbsPath = base_path($profileRelPath);
        if (File::exists($profileAbsPath)) {
            File::deleteDirectory($profileAbsPath);
        }

        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@session_portable_test',
            'type' => 'growth',
            'browser_profile_path' => $profileRelPath,
            'status' => 'needs_relogin',
        ]);

        $validStateJson = json_encode([
            'cookies' => [
                ['name' => 'sessionid', 'value' => 'tok_abc_123', 'domain' => '.tiktok.com', 'path' => '/'],
                ['name' => 'tt_csrf_token', 'value' => 'csrf_xyz', 'domain' => '.tiktok.com', 'path' => '/'],
            ],
            'origins' => [
                [
                    'origin' => 'https://www.tiktok.com',
                    'localStorage' => [
                        ['name' => 'user_pref', 'value' => 'vi-VN'],
                    ],
                ],
            ],
        ]);

        // 1. Từ chối JSON sai định dạng
        $badResult = $sessionManager->saveSessionStateJson($channel, '{"invalid":true}');
        $this->assertFalse($badResult['success']);

        // 2. Lưu Session JSON hợp lệ vào DB & đĩa
        $saveResult = $sessionManager->saveSessionStateJson($channel, $validStateJson);
        $this->assertTrue($saveResult['success']);
        $this->assertEquals(2, $saveResult['cookie_count']);

        $channel->refresh();
        $this->assertEquals('active', $channel->status);
        $this->assertNotEmpty($channel->session_state);
        $this->assertNotNull($channel->session_updated_at);
        $this->assertFileExists($sessionManager->getSessionStateFilePath($channel));

        // 3. Giả lập redeploy container sạch đĩa -> DB vẫn khôi phục lại file session_state.json
        File::deleteDirectory($profileAbsPath);
        $this->assertDirectoryDoesNotExist($profileAbsPath);

        $restoredPath = $sessionManager->ensureStorageStateOnDisk($channel);
        $this->assertNotNull($restoredPath);
        $this->assertFileExists($restoredPath);

        // 4. Tạo thư mục Cache nặng giả lập bên cạnh file session -> Export ZIP phải tự lọc bỏ Cache
        $cacheDir = $profileAbsPath . DIRECTORY_SEPARATOR . 'Default' . DIRECTORY_SEPARATOR . 'Cache';
        File::makeDirectory($cacheDir, 0755, true);
        File::put($cacheDir . DIRECTORY_SEPARATOR . 'heavy_blob.bin', str_repeat('X', 2048));

        $zipPath = $sessionManager->exportSessionZip($channel);
        $this->assertNotNull($zipPath);
        $this->assertFileExists($zipPath);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $foundState = false;
        $foundCache = false;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entryName = $zip->getNameIndex($index);
            if (str_ends_with($entryName, 'session_state.json')) {
                $foundState = true;
            }
            if (str_contains($entryName, 'Cache/heavy_blob.bin')) {
                $foundCache = true;
            }
        }
        $zip->close();
        @File::delete($zipPath);
        File::deleteDirectory($profileAbsPath);

        $this->assertTrue($foundState);
        $this->assertFalse($foundCache);
    }

    /**
     * Test 2: Livewire ChannelIndex hỗ trợ In Session JSON và Import trực tiếp qua UI.
     */
    public function test_livewire_channel_index_session_json_export_and_import(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@ui_session_test',
            'type' => 'growth',
            'browser_profile_path' => 'storage/app/browser_profiles/ui_session_test',
            'status' => 'needs_relogin',
        ]);

        $sampleJson = json_encode([
            'cookies' => [
                ['name' => 'sid_tt', 'value' => 'secret_token_999', 'domain' => '.tiktok.com', 'path' => '/'],
            ],
            'origins' => [],
        ]);

        Livewire::test(ChannelIndex::class)
            ->call('openSessionModal', $channel->id)
            ->set('importSessionJsonInput', $sampleJson)
            ->call('importSessionJson')
            ->assertSet('managingSessionStatus', 'active')
            ->call('loadExportedSessionJson');

        $channel->refresh();
        $this->assertStringContainsString('secret_token_999', $channel->session_state);

        // Kiểm tra thêm định dạng mảng JSON từ extension Cookie-Editor (sameSite: no_restriction, expirationDate)
        $cookieEditorArrayJson = json_encode([
            [
                'name' => 'sessionid',
                'value' => 'cookie_editor_val_123',
                'domain' => '.tiktok.com',
                'path' => '/',
                'sameSite' => 'no_restriction',
                'expirationDate' => 1893456000.5,
                'httpOnly' => true,
            ],
        ]);

        $sessionManager = app(SessionManagerService::class);
        $importResult = $sessionManager->saveSessionStateJson($channel, $cookieEditorArrayJson);
        $this->assertTrue($importResult['success']);
        $this->assertEquals(1, $importResult['cookie_count']);

        $decodedSaved = json_decode($channel->fresh()->session_state, true);
        $this->assertEquals('None', $decodedSaved['cookies'][0]['sameSite']);
        $this->assertTrue($decodedSaved['cookies'][0]['secure']);
        $this->assertEquals(1893456000.5, $decodedSaved['cookies'][0]['expires']);

        $profileAbsPath = base_path('storage/app/browser_profiles/ui_session_test');
        if (File::exists($profileAbsPath)) {
            File::deleteDirectory($profileAbsPath);
        }
    }

    /**
     * Test 3: Series Phim AI 5 tập x 60 giây nối tiếp cốt truyện & đẩy đầy đủ lên Google Sheet.
     */
    public function test_series_generator_creates_5_connected_60s_episodes(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@scifi_series_channel',
            'type' => 'growth',
            'content_stream' => 'universe',
            'custom_prompt_directive' => 'Phim ngắn khoa học viễn tưởng không gian sâu, nhịp điệu kịch tính',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/scifi_series',
            'status' => 'active',
        ]);

        $seriesGenerator = app(SeriesGeneratorService::class);
        $result = $seriesGenerator->createSeriesAndGenerateEpisodes(
            channel: $channel,
            title: 'Trạm Vũ Trụ Số 9',
            storyPremise: 'Phi hành gia phát hiện tín hiệu lạ từ hố đen nhân tạo',
            characterBible: 'Phi hành gia Minh mặc bộ giáp trắng viền cam, tông phim điện ảnh tối',
            totalEpisodes: 5,
            episodeDurationSeconds: 60
        );

        $series = $result['series'];
        $tasks = $result['tasks'];

        $this->assertInstanceOf(VideoSeries::class, $series);
        $this->assertEquals(5, $series->total_episodes);
        $this->assertEquals(60, $series->episode_duration_seconds);
        $this->assertCount(5, $tasks);

        foreach ($tasks as $index => $task) {
            $expectedEpisode = $index + 1;
            $this->assertEquals($series->id, $task->series_id);
            $this->assertEquals($expectedEpisode, $task->episode_number);
            $this->assertStringContainsString("Tập {$expectedEpisode}/5", $task->title);
            $this->assertNull($task->product_id);
            $this->assertCount(6, $task->script_data['visual_prompts']);
        }

        // Kiểm tra Prompt Builder cho Tập 2 tự động chèn tóm tắt Tập 1 & Character Bible
        $promptBuilder = app(ScriptPromptBuilder::class);
        $ep2Prompt = $promptBuilder->buildPromptForTask($tasks[1]);
        $this->assertStringContainsString('DIỄN BIẾN CÁC TẬP TRƯỚC', $ep2Prompt);
        $this->assertStringContainsString('Tập 1:', $ep2Prompt);
        $this->assertStringContainsString('Phi hành gia Minh mặc bộ giáp trắng viền cam', $ep2Prompt);

        // Kiểm tra cả 5 tập đã được đẩy lên Google Sheet Queue
        $sheetRows = $this->sheetBridgeService->readAllMockRows();
        $this->assertCount(5, $sheetRows);
        $this->assertEquals('READY_FOR_MUSE', $sheetRows[4]['status']);
    }

    /**
     * Test 4: Chuyển hướng kênh từ Growth (xây kênh) -> Affiliate (bán hàng) làm thay đổi hướng kịch bản mẫu ngay lập tức.
     */
    public function test_channel_pivot_from_growth_to_affiliate_changes_sample_script_direction(): void
    {
        Product::query()->create([
            'platform' => 'tiktok',
            'product_name' => 'Đèn Ngủ Phi Hành Gia Chiếu Sao Thiên Hà',
            'external_product_id' => 'SP-STAR-01',
            'affiliate_url' => 'https://vt.tiktok.com/star-lamp',
            'notes' => 'Chiếu bầu trời sao 360 độ cực chill',
            'is_active' => true,
        ]);

        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@pivot_channel',
            'type' => 'growth',
            'content_stream' => 'universe',
            'custom_prompt_directive' => 'Xây kênh chia sẻ kiến thức vũ trụ thuần túy',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/pivot_test',
            'status' => 'active',
        ]);

        // Giai đoạn 1: Growth -> xem thử kịch bản mẫu không nhắc giỏ hàng
        $component = Livewire::test(ChannelFormModal::class)
            ->call('openModal', $channel->id)
            ->call('previewSampleScript');

        $growthPreview = $component->get('samplePreview');
        $this->assertIsArray($growthPreview);
        $this->assertStringNotContainsString('Giỏ Hàng', $growthPreview['voice_script']);

        // Giai đoạn 2: Kênh đã lớn -> chuyển Type sang Affiliate + đổi Prompt bán hàng
        $component
            ->set('type', 'affiliate')
            ->set('content_stream', 'product_sales')
            ->set('custom_prompt_directive', 'Chuyển sang review đèn chiếu sao thiên hà và chốt đơn giỏ hàng góc trái')
            ->call('previewSampleScript');

        $affiliatePreview = $component->get('samplePreview');
        $this->assertIsArray($affiliatePreview);
        $this->assertStringContainsString('Giỏ Hàng', $affiliatePreview['voice_script']);
        $this->assertStringContainsString('Đèn Ngủ Phi Hành Gia', $affiliatePreview['title']);

        // Lưu thay đổi vào DB
        $component->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('channels', [
            'id' => $channel->id,
            'type' => 'affiliate',
            'content_stream' => 'product_sales',
        ]);
    }

    /**
     * Test 5: Telegram lệnh /series và /pivot hoạt động chính xác.
     */
    public function test_telegram_series_and_pivot_commands(): void
    {
        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@tg_series_channel',
            'type' => 'growth',
            'content_stream' => 'spirituality',
            'render_driver' => 'muse_sheet_bridge',
            'browser_profile_path' => 'storage/app/browser_profiles/tg_series_test',
            'status' => 'active',
        ]);

        $adminChatId = (string) env('TELEGRAM_ADMIN_CHAT_ID', '123456789');
        $mockBot = $this->createMock(NotificationBotInterface::class);
        $mockBot->expects($this->atLeast(2))->method('sendMessage')->willReturn(true);

        $telegramService = new TelegramCommandService(
            $mockBot,
            app(\App\Services\HumanLikeSchedulerService::class),
            $this->sheetBridgeService,
            app(ScriptPromptBuilder::class),
            app(\App\Core\Contracts\LlmDriverInterface::class)
        );

        // 1. Tạo series 3 tập qua Telegram
        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => "/series {$channel->id} 3 Hành trình tìm lại sự bình yên nội tâm",
            ],
        ]);

        $this->assertEquals(3, VideoTask::query()->where('channel_id', $channel->id)->count());

        // 2. Chuyển hướng kênh sang Affiliate qua Telegram /pivot
        $telegramService->handleUpdate([
            'message' => [
                'chat' => ['id' => $adminChatId],
                'text' => "/pivot {$channel->id} affiliate product_sales Review trầm hương thư giãn gắn giỏ hàng",
            ],
        ]);

        $channel->refresh();
        $this->assertEquals('affiliate', $channel->type);
        $this->assertEquals('product_sales', $channel->content_stream);
        $this->assertEquals('Review trầm hương thư giãn gắn giỏ hàng', $channel->custom_prompt_directive);
    }

    /**
     * Test 6: GitHub Actions Worker (không có file trên đĩa) tự tải video từ source_video_url trước khi publish.
     */
    public function test_github_actions_stateless_publish_downloads_source_video_url(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'cdn.museai.test/video_remote.mp4' => \Illuminate\Support\Facades\Http::response('FAKE_MP4_STREAM_DATA', 200),
        ]);

        $channel = Channel::query()->create([
            'platform' => 'tiktok',
            'channel_name' => '@gha_worker_channel',
            'type' => 'growth',
            'browser_profile_path' => 'storage/app/browser_profiles/gha_worker_test',
            'status' => 'active',
        ]);

        $task = VideoTask::query()->create([
            'channel_id' => $channel->id,
            'task_type' => 'growth_reup_clone',
            'title' => 'Tập 1/5: Video từ Cloud URL',
            'caption' => 'Caption test GitHub Actions',
            'hashtags' => '#fyp #viral',
            'video_path' => '/non-existent-render-path/video_999.mp4',
            'source_video_url' => 'https://cdn.museai.test/video_remote.mp4',
            'status' => 'ready_in_vault',
            'current_step' => 'Chờ xuất bản',
            'progress' => 100,
            'scheduled_at' => now()->subMinute(),
        ]);

        \Illuminate\Support\Facades\Artisan::call('schedule:dispatch-posts', ['--sync' => true]);

        $refreshed = $task->fresh();
        $this->assertEquals('published', $refreshed->status);
        $this->assertFileExists($refreshed->video_path);
        $this->assertEquals('FAKE_MP4_STREAM_DATA', File::get($refreshed->video_path));

        @File::delete($refreshed->video_path);
    }
}
