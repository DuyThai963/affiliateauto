<?php

namespace App\Services;

use App\Core\Contracts\LlmDriverInterface;
use App\Core\Contracts\NotificationBotInterface;
use App\Jobs\PublishVideoJob;
use App\Jobs\RenderVideoJob;
use App\Models\ApiKey;
use App\Models\Channel;
use App\Models\Product;
use App\Models\SystemSetting;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class TelegramCommandService
{
    public function __construct(
        protected NotificationBotInterface $notificationBot,
        protected HumanLikeSchedulerService $scheduler,
        protected GoogleSheetBridgeService $sheetBridgeService,
        protected ScriptPromptBuilder $promptBuilder,
        protected LlmDriverInterface $llmDriver
    ) {
    }

    /**
     * Xử lý Webhook Update từ Telegram Bot API.
     *
     * @param array<string, mixed> $update
     */
    public function handleUpdate(array $update): void
    {
        $message = $update['message'] ?? null;
        if (!is_array($message)) {
            return;
        }

        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));

        if (empty($chatId) || empty($text)) {
            return;
        }

        $adminChatId = (string) env('TELEGRAM_ADMIN_CHAT_ID', '');
        if (!empty($adminChatId) && $chatId !== $adminChatId) {
            Log::warning("TelegramCommandService: Từ chối truy cập trái phép từ chat_id {$chatId}");
            $this->notificationBot->sendMessage($chatId, '⛔ Bạn không có quyền điều khiển hệ thống AffiliateAuto.');
            return;
        }

        $parts = preg_split('/\s+/', $text);
        $command = strtolower($parts[0] ?? '');
        $argument = $parts[1] ?? null;

        match ($command) {
            '/start', '/help' => $this->handleHelp($chatId),
            '/status' => $this->handleStatus($chatId),
            '/produce' => $this->handleProduce($chatId),
            '/mode' => $this->handleToggleMode($chatId),
            '/approve' => $this->handleApprove($chatId, $argument),
            '/retry' => $this->handleRetry($chatId, $argument),
            '/publish' => $this->handleManualPublish($chatId, $argument),
            '/niche' => $this->handleNiche($chatId, $parts),
            '/pivot' => $this->handlePivot($chatId, $parts),
            '/prompt' => $this->handlePrompt($chatId, $parts),
            '/series' => $this->handleSeries($chatId, $parts),
            '/sync_sheet' => $this->handleSyncSheet($chatId),
            '/muse_done' => $this->handleMuseDone($chatId, $parts),
            default => $this->notificationBot->sendMessage($chatId, "❓ Lệnh không hợp lệ. Gõ /help để xem danh sách lệnh."),
        };
    }

    protected function handleHelp(string $chatId): void
    {
        $helpText = implode("\n", [
            "🤖 <b>AFFILIATEAUTO CONTROL BOT</b>",
            "",
            "<b>Quản lý hệ thống:</b>",
            "/status - Xem tình trạng kênh, kho đệm và API quota",
            "/produce - Kích hoạt sinh kịch bản dự trữ ngay",
            "/approve &lt;id&gt; - Duyệt video chờ ở chế độ Co-Pilot",
            "/retry &lt;id&gt; - Thử lại tác vụ bị lỗi",
            "/publish &lt;id&gt; - Gửi video + caption về Telegram để đăng",
            "/mode - Chuyển đổi Auto-Pilot ↔ Co-Pilot",
            "",
            "<b>Google Sheet, Series AI & Chuyển Hướng Kênh:</b>",
            "/niche &lt;id&gt; &lt;stream&gt; &lt;directive&gt; - Khóa mạch nội dung kênh",
            "/pivot &lt;id&gt; &lt;growth|affiliate&gt; &lt;stream&gt; [directive] - Chuyển hướng kênh (Xây kênh ↔ Bán hàng)",
            "/prompt &lt;channel_id&gt; [count] - Sinh kịch bản 60s đẩy lên Google Sheet",
            "/series &lt;channel_id&gt; &lt;episodes&gt; &lt;premise&gt; - Tạo bộ Series phim AI nhiều tập nối tiếp",
            "/sync_sheet - Quét Google Sheet kéo video về kho 5TB",
            "/muse_done &lt;task_id&gt; &lt;video_url_or_id&gt; - Nạp video MuseAI và đưa vào lịch đăng",
        ]);

        $this->notificationBot->sendMessage($chatId, $helpText);
    }

    protected function handleStatus(string $chatId): void
    {
        $activeChannels = Channel::query()->where('status', 'active')->count();
        $reloginChannels = Channel::query()->where('status', 'needs_relogin')->count();
        $readyInVault = VideoTask::query()->where('status', 'ready_in_vault')->count();
        $waitingApproval = VideoTask::query()->where('status', 'waiting_approval')->count();
        $failedTasks = VideoTask::query()->where('status', 'failed')->count();
        $publishedToday = VideoTask::query()
            ->where('status', 'published')
            ->where('published_at', '>=', Carbon::today())
            ->count();

        $activeKeys = ApiKey::query()->where('is_active', true)->get();
        $usedToday = (int) $activeKeys->sum('used_today');
        $dailyLimit = (int) $activeKeys->sum('daily_limit');
        $mode = (string) SystemSetting::get('master_operation_mode', 'auto_pilot');

        $statusText = implode("\n", [
            "📊 <b>TRẠNG THÁI HỆ THỐNG AFFILIATEAUTO</b>",
            "• Chế độ: <b>{$mode}</b>",
            "• Kênh hoạt động: <b>{$activeChannels}</b> (Cần đăng nhập lại: {$reloginChannels})",
            "• Kho đệm (Ready in Vault): <b>{$readyInVault}</b>",
            "• Chờ duyệt (Co-Pilot): <b>{$waitingApproval}</b>",
            "• Đã đăng hôm nay: <b>{$publishedToday}</b>",
            "• Tác vụ lỗi: <b>{$failedTasks}</b>",
            "• API Quota hôm nay: <b>{$usedToday} / {$dailyLimit}</b>",
        ]);

        $this->notificationBot->sendMessage($chatId, $statusText);
    }

    protected function handleProduce(string $chatId): void
    {
        Artisan::call('app:produce-buffer-content');
        $output = trim(Artisan::output());
        $summary = mb_substr($output ?: 'Đã kích hoạt lệnh nạp kho đệm.', 0, 800);
        $this->notificationBot->sendMessage($chatId, "⚡ <b>KẾT QUẢ NẠP KHO ĐỆM</b>\n<pre>{$summary}</pre>");
    }

    protected function handleToggleMode(string $chatId): void
    {
        $currentMode = (string) SystemSetting::get('master_operation_mode', 'auto_pilot');
        $nextMode = $currentMode === 'auto_pilot' ? 'co_pilot' : 'auto_pilot';
        SystemSetting::set('master_operation_mode', $nextMode, 'Master operation mode toggled via Telegram');

        $this->notificationBot->sendMessage($chatId, "🔄 Đã chuyển chế độ vận hành sang: <b>{$nextMode}</b>");
    }

    protected function handleApprove(string $chatId, ?string $rawTaskId): void
    {
        $taskId = (int) $rawTaskId;
        if ($taskId <= 0) {
            $this->notificationBot->sendMessage($chatId, '⚠️ Cú pháp: <code>/approve &lt;task_id&gt;</code>');
            return;
        }

        $task = VideoTask::query()->with('channel')->find($taskId);
        if ($task === null || $task->status !== 'waiting_approval') {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy tác vụ #{$taskId} ở trạng thái chờ duyệt.");
            return;
        }

        $slot = $task->channel ? $this->scheduler->calculateNextPublishSlot($task->channel) : Carbon::now()->addMinutes(10);
        $scheduledTime = $slot ?: Carbon::now();

        $task->update([
            'status' => 'ready_in_vault',
            'current_step' => 'Đã phê duyệt qua Telegram! Lịch: ' . $scheduledTime->format('H:i d/m'),
            'scheduled_at' => $scheduledTime,
        ]);

        $this->notificationBot->sendMessage($chatId, "✅ Đã duyệt Task #{$taskId}. Lịch đăng: <b>{$scheduledTime->format('H:i d/m')}</b>");
    }

    protected function handleRetry(string $chatId, ?string $rawTaskId): void
    {
        $taskId = (int) $rawTaskId;
        if ($taskId <= 0) {
            $this->notificationBot->sendMessage($chatId, '⚠️ Cú pháp: <code>/retry &lt;task_id&gt;</code>');
            return;
        }

        $task = VideoTask::query()->find($taskId);
        if ($task === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy tác vụ #{$taskId}.");
            return;
        }

        if (!empty($task->video_path) && File::exists($task->video_path)) {
            $task->update([
                'status' => 'ready_in_vault',
                'current_step' => 'Thử lại xuất bản qua Telegram...',
                'error_log' => null,
            ]);
            PublishVideoJob::dispatch($task->id);
            $this->notificationBot->sendMessage($chatId, "🔁 Đã đưa Task #{$taskId} vào hàng đợi xuất bản.");
            return;
        }

        $task->update([
            'status' => 'assets_ready',
            'current_step' => 'Thử lại dựng video qua Telegram...',
            'error_log' => null,
            'progress' => 30,
        ]);
        RenderVideoJob::dispatch($task->id);
        $this->notificationBot->sendMessage($chatId, "🔁 Đã đưa Task #{$taskId} vào hàng đợi dựng video.");
    }

    protected function handleManualPublish(string $chatId, ?string $rawTaskId): void
    {
        $taskId = (int) $rawTaskId;
        if ($taskId <= 0) {
            $this->notificationBot->sendMessage($chatId, '⚠️ Cú pháp: <code>/publish &lt;task_id&gt;</code>');
            return;
        }

        $task = VideoTask::query()->with(['channel', 'product'])->find($taskId);
        if ($task === null || empty($task->video_path)) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Tác vụ #{$taskId} chưa có video để gửi.");
            return;
        }

        $lines = [
            "🎬 <b>VIDEO #{$task->id} - {$task->title}</b>",
            "📺 Kênh: " . ($task->channel?->channel_name ?? 'N/A'),
            "",
            trim(($task->caption ?? '') . ' ' . ($task->hashtags ?? '')),
        ];

        if ($task->product) {
            $lines[] = "";
            $lines[] = "🛒 Sản phẩm: <b>{$task->product->product_name}</b>";
        }

        $this->notificationBot->sendVideo($chatId, $task->video_path, implode("\n", $lines));
    }

    /**
     * Xử lý lệnh: /niche {channel_id} {stream} {directive}
     *
     * @param array<int, string> $parts
     */
    protected function handleNiche(string $chatId, array $parts): void
    {
        $channelId = (int) ($parts[1] ?? 0);
        $stream = trim((string) ($parts[2] ?? ''));

        if ($channelId <= 0 || empty($stream)) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Cú pháp: <code>/niche &lt;channel_id&gt; &lt;stream&gt; [directive]</code>\nCác stream: <code>product_sales, science, medical_health, universe, spirituality, custom</code>");
            return;
        }

        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy kênh #{$channelId}.");
            return;
        }

        // Toàn bộ phần còn lại từ vị trí index 3 trở đi là directive
        $directiveParts = array_slice($parts, 3);
        $directive = !empty($directiveParts) ? implode(' ', $directiveParts) : null;

        $channel->update([
            'content_stream' => $stream,
            'custom_prompt_directive' => $directive,
        ]);

        $reply = implode("\n", [
            "✅ <b>ĐÃ CẬP NHẬT MẠCH NỘI DUNG KÊNH #{$channel->id}</b>",
            "📺 Tên kênh: <b>{$channel->channel_name}</b>",
            "🎯 Content Stream: <code>{$stream}</code>",
            "📝 Chỉ thị prompt: " . ($directive ? "<i>{$directive}</i>" : "<i>(Mặc định theo stream)</i>"),
        ]);

        $this->notificationBot->sendMessage($chatId, $reply);
    }

    /**
     * Xử lý lệnh: /prompt {channel_id} {count}
     *
     * @param array<int, string> $parts
     */
    protected function handlePrompt(string $chatId, array $parts): void
    {
        $channelId = (int) ($parts[1] ?? 0);
        $count = (int) ($parts[2] ?? 1);

        if ($channelId <= 0) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Cú pháp: <code>/prompt &lt;channel_id&gt; [count]</code>");
            return;
        }

        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy kênh #{$channelId}.");
            return;
        }

        $count = max(1, min(10, $count));
        $generatedTitles = [];

        for ($index = 1; $index <= $count; $index++) {
            $product = null;
            if ($channel->type === 'affiliate') {
                $product = Product::query()->where('is_active', true)->inRandomOrder()->first();
            }

            // Tạo VideoTask mới
            $videoTask = VideoTask::query()->create([
                'channel_id' => $channel->id,
                'product_id' => $product?->id,
                'task_type' => $channel->type === 'growth' ? 'growth_reup_clone' : 'affiliate_original',
                'status' => 'pending',
                'current_step' => 'Khởi tạo kịch bản Muse 60s qua Telegram',
                'progress' => 0,
            ]);

            // Sinh prompt tuân thủ niche
            $prompt = $this->promptBuilder->buildMuse60sPrompt($channel, $product);

            // Gọi LLM
            $scriptData = $this->llmDriver->generateScript($prompt, [
                'channel_type' => $channel->type,
                'product_name' => $product?->product_name,
                'render_driver' => 'muse_sheet_bridge',
            ]);

            $videoSummary = $scriptData->videoSummary ?: ($scriptData->hookText ?: $scriptData->title);

            $videoTask->update([
                'title' => $scriptData->title,
                'caption' => $scriptData->caption,
                'hashtags' => $scriptData->hashtags,
                'script_data' => $scriptData->toArray(),
                'video_summary' => $videoSummary,
                'status' => 'assets_ready',
                'current_step' => 'Đã đẩy prompt 60s lên Google Sheet (READY_FOR_MUSE)',
                'progress' => 30,
            ]);

            // Đẩy thẳng lên Google Sheet Queue
            $this->sheetBridgeService->pushTaskToSheet($videoTask);
            $generatedTitles[] = "#{$videoTask->id}: {$scriptData->title}";
        }

        $reply = implode("\n", [
            "⚡ <b>ĐÃ SINH {$count} KỊCH BẢN VÀ ĐẨY LÊN GOOGLE SHEET!</b>",
            "📺 Kênh: <b>{$channel->channel_name}</b> (Niche: {$channel->content_stream})",
            "",
            implode("\n", $generatedTitles),
            "",
            "Trạng thái trên Sheet: <code>READY_FOR_MUSE</code>",
        ]);

        $this->notificationBot->sendMessage($chatId, $reply);
    }

    /**
     * Xử lý lệnh: /sync_sheet
     */
    protected function handleSyncSheet(string $chatId): void
    {
        $syncedCount = $this->sheetBridgeService->syncCompletedTasksFromSheet();

        if ($syncedCount > 0) {
            $this->notificationBot->sendMessage($chatId, "🎉 <b>ĐỒNG BỘ GOOGLE SHEET THÀNH CÔNG!</b>\nĐã kéo <b>{$syncedCount}</b> video MuseAI về kho đệm và lưu trữ kho Cloud 5TB.");
        } else {
            $this->notificationBot->sendMessage($chatId, "ℹ️ Đã quét Google Sheet: Không có video mới nào ở trạng thái <code>MUSE_DONE</code>.");
        }
    }

    /**
     * Xử lý lệnh: /muse_done {task_id} {video_url_or_id}
     *
     * @param array<int, string> $parts
     */
    protected function handleMuseDone(string $chatId, array $parts): void
    {
        $taskId = (int) ($parts[1] ?? 0);
        $videoUrlOrId = trim((string) ($parts[2] ?? ''));

        if ($taskId <= 0 || empty($videoUrlOrId)) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Cú pháp: <code>/muse_done &lt;task_id&gt; &lt;video_url_or_id&gt;</code>");
            return;
        }

        $task = VideoTask::query()->with('channel')->find($taskId);
        if ($task === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy tác vụ #{$taskId}.");
            return;
        }

        $success = $this->sheetBridgeService->markTaskCompletedManually($taskId, $videoUrlOrId);

        if ($success) {
            $refreshedTask = $task->fresh();
            $reply = implode("\n", [
                "✅ <b>ĐÃ NẠP VIDEO MUSE CHO TASK #{$taskId}!</b>",
                "📺 Kênh: <b>" . ($refreshedTask->channel?->channel_name ?? 'N/A') . "</b>",
                "🎬 Trạng thái: <code>{$refreshedTask->status}</code>",
                "📦 Lưu trữ: Đã sao lưu sang kho Cloud 5TB và đưa vào hàng đợi đăng TikTok.",
            ]);
            $this->notificationBot->sendMessage($chatId, $reply);
        } else {
            $this->notificationBot->sendMessage($chatId, "❌ Thất bại khi xử lý video Muse cho Task #{$taskId}. Vui lòng kiểm tra lại log.");
        }
    }

    /**
     * Xử lý lệnh: /pivot {channel_id} {growth|affiliate} {stream} [directive]
     *
     * @param array<int, string> $parts
     */
    protected function handlePivot(string $chatId, array $parts): void
    {
        $channelId = (int) ($parts[1] ?? 0);
        $newType = strtolower(trim((string) ($parts[2] ?? '')));
        $newStream = trim((string) ($parts[3] ?? ''));

        if ($channelId <= 0 || !in_array($newType, ['growth', 'affiliate'], true) || empty($newStream)) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Cú pháp: <code>/pivot &lt;channel_id&gt; &lt;growth|affiliate&gt; &lt;stream&gt; [directive]</code>");
            return;
        }

        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy kênh #{$channelId}.");
            return;
        }

        $directiveParts = array_slice($parts, 4);
        $directive = !empty($directiveParts) ? implode(' ', $directiveParts) : $channel->custom_prompt_directive;

        $channel->update([
            'type' => $newType,
            'content_stream' => $newStream,
            'custom_prompt_directive' => $directive,
        ]);

        $reply = implode("\n", [
            "🔄 <b>ĐÃ CHUYỂN HƯỚNG KÊNH #{$channel->id} ({$channel->channel_name})</b>",
            "• Loại kênh mới: <b>" . strtoupper($newType) . "</b>",
            "• Mạch nội dung: <code>{$newStream}</code>",
            "• Chỉ thị prompt: " . ($directive ? "<i>{$directive}</i>" : "<i>(Mặc định)</i>"),
        ]);

        $this->notificationBot->sendMessage($chatId, $reply);
    }

    /**
     * Xử lý lệnh: /series {channel_id} {episodes} {premise}
     *
     * @param array<int, string> $parts
     */
    protected function handleSeries(string $chatId, array $parts): void
    {
        $channelId = (int) ($parts[1] ?? 0);
        $episodes = (int) ($parts[2] ?? 5);
        $premiseParts = array_slice($parts, 3);
        $premise = trim(implode(' ', $premiseParts));

        if ($channelId <= 0 || empty($premise)) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Cú pháp: <code>/series &lt;channel_id&gt; &lt;số_tập&gt; &lt;cốt_truyện&gt;</code>");
            return;
        }

        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->notificationBot->sendMessage($chatId, "⚠️ Không tìm thấy kênh #{$channelId}.");
            return;
        }

        $seriesGenerator = app(SeriesGeneratorService::class);
        $result = $seriesGenerator->createSeriesAndGenerateEpisodes(
            channel: $channel,
            title: mb_substr($premise, 0, 80),
            storyPremise: $premise,
            totalEpisodes: max(1, min(20, $episodes)),
            episodeDurationSeconds: 60
        );

        $episodeLines = [];
        foreach ($result['tasks'] as $task) {
            $episodeLines[] = "• Tập {$task->episode_number}: #{$task->id} - {$task->title}";
        }

        $reply = implode("\n", [
            "🎬 <b>ĐÃ KHỞI TẠO SERIES {$result['series']->total_episodes} TẬP (60s/TẬP)!</b>",
            "📺 Kênh: <b>{$channel->channel_name}</b> ({$channel->type} / {$channel->content_stream})",
            "",
            implode("\n", $episodeLines),
        ]);

        $this->notificationBot->sendMessage($chatId, $reply);
    }
}
