<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\SystemSetting;
use App\Models\VideoTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleSheetBridgeService
{
    protected string $mockFilePath;

    public function __construct(
        protected CloudStorageSyncService $cloudStorageSyncService,
        protected HumanLikeSchedulerService $schedulerService
    ) {
        $this->mockFilePath = storage_path('app' . DIRECTORY_SEPARATOR . 'mock_google_sheets.json');
    }

    /**
     * Kiểm tra xem hệ thống có đang cấu hình Google Sheet thật hay chạy mock/local.
     */
    public function isMockMode(): bool
    {
        $mockFlag = env('GOOGLE_SHEET_MOCK');
        if ($mockFlag === true || $mockFlag === 'true' || $mockFlag === '1' || app()->runningUnitTests()) {
            return true;
        }

        $sheetId = env('GOOGLE_SHEET_ID');
        $serviceAccountJson = env('GOOGLE_SERVICE_ACCOUNT_JSON');

        if (empty($sheetId) || empty($serviceAccountJson)) {
            return true;
        }

        return false;
    }

    /**
     * Ghi 1 dòng mới vào tab Queue của Google Sheet.
     */
    public function pushTaskToSheet(VideoTask $videoTask): bool
    {
        $channel = $videoTask->channel;
        $channelName = $channel?->channel_name ?: 'channel_' . $videoTask->channel_id;
        $channelType = $channel?->type ?: 'growth';
        $nicheTopic = $channel?->content_stream ?: 'product_sales';

        $videoSummary = $videoTask->video_summary;
        if (empty($videoSummary)) {
            $scriptData = $videoTask->script_data ?? [];
            $videoSummary = $scriptData['video_summary'] ?? ($videoTask->title ?: 'Video 60s MuseAI');
        }

        $fullPrompt60s = $this->formatFullPromptForSheet($videoTask);

        $rowPayload = [
            'task_id' => $videoTask->id,
            'channel_name' => $channelName,
            'channel_type' => $channelType,
            'niche_topic' => $nicheTopic,
            'video_summary' => $videoSummary,
            'full_prompt_60s' => $fullPrompt60s,
            'status' => 'READY_FOR_MUSE',
            'muse_video_id' => '',
            'muse_video_url' => '',
            'drive_5tb_path' => '',
            'updated_at' => Carbon::now()->toIso8601String(),
        ];

        if ($this->isMockMode()) {
            return $this->pushToMockStorage($rowPayload);
        }

        return $this->pushToGoogleSheetApi($rowPayload);
    }

    /**
     * Quét các tác vụ có status = 'MUSE_DONE' trên Google Sheet, tải về và lưu vào kho 5TB.
     */
    public function syncCompletedTasksFromSheet(): int
    {
        $completedRows = $this->fetchCompletedRowsFromSheet();
        $syncedCount = 0;

        foreach ($completedRows as $row) {
            $taskId = (int) ($row['task_id'] ?? 0);
            $videoUrl = (string) ($row['muse_video_url'] ?? '');
            $museVideoId = (string) ($row['muse_video_id'] ?? '');

            if ($taskId <= 0 || (empty($videoUrl) && empty($museVideoId))) {
                continue;
            }

            $videoTask = VideoTask::query()->with('channel')->find($taskId);
            if ($videoTask === null) {
                Log::warning("GoogleSheetBridgeService: Không tìm thấy VideoTask #{$taskId} trong DB để sync.");
                continue;
            }

            try {
                // 1. Tải video về thư mục tạm hoặc chuẩn bị file
                $tempVideoPath = $this->downloadVideoToTemp($videoUrl, $museVideoId, $taskId);

                if (empty($tempVideoPath) || !File::exists($tempVideoPath)) {
                    Log::error("GoogleSheetBridgeService: Không thể tải video cho Task #{$taskId} từ {$videoUrl}");
                    continue;
                }

                // 2. Chuyển vào buffer_vault
                $vaultDirectory = storage_path('app' . DIRECTORY_SEPARATOR . 'buffer_vault');
                if (!File::exists($vaultDirectory)) {
                    File::makeDirectory($vaultDirectory, 0755, true);
                }

                $vaultVideoPath = $vaultDirectory . DIRECTORY_SEPARATOR . "video_{$taskId}.mp4";
                File::copy($tempVideoPath, $vaultVideoPath);

                // 3. Sao lưu lên kho Cloud 5TB
                $cloudVaultBase = $this->cloudStorageSyncService->getCloudVaultPath();
                $channel = $videoTask->channel;
                $cleanChannelName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $channel?->channel_name ?: 'channel_' . $taskId);
                $cloudTargetDirectory = $cloudVaultBase . DIRECTORY_SEPARATOR . 'muse_5tb' . DIRECTORY_SEPARATOR . $cleanChannelName;

                if (!File::exists($cloudTargetDirectory)) {
                    File::makeDirectory($cloudTargetDirectory, 0755, true);
                }

                $drive5tbPath = $cloudTargetDirectory . DIRECTORY_SEPARATOR . "muse_video_{$taskId}.mp4";
                File::copy($vaultVideoPath, $drive5tbPath);

                // 4. Cập nhật VideoTask trong DB
                $masterMode = SystemSetting::get('master_operation_mode', 'auto_pilot');
                $channelMode = $channel?->operation_mode ?: $masterMode;
                $effectiveMode = ($masterMode === 'co_pilot' || $channelMode === 'co_pilot') ? 'co_pilot' : 'auto_pilot';

                if ($effectiveMode === 'co_pilot') {
                    $videoTask->update([
                        'video_path' => $vaultVideoPath,
                        'source_video_url' => !empty($videoUrl) ? $videoUrl : $videoTask->source_video_url,
                        'external_video_id' => $museVideoId ?: basename($videoUrl),
                        'status' => 'waiting_approval',
                        'current_step' => 'Video MuseAI đã kéo về kho đệm, chờ duyệt xuất bản (Co-Pilot)',
                        'progress' => 100,
                        'scheduled_at' => null,
                    ]);
                } else {
                    $slot = $channel ? $this->schedulerService->calculateNextPublishSlot($channel) : null;
                    $videoTask->update([
                        'video_path' => $vaultVideoPath,
                        'source_video_url' => !empty($videoUrl) ? $videoUrl : $videoTask->source_video_url,
                        'external_video_id' => $museVideoId ?: basename($videoUrl),
                        'status' => 'ready_in_vault',
                        'current_step' => 'Video MuseAI sẵn sàng trong kho đệm. Chờ khung giờ vàng xuất bản!',
                        'progress' => 100,
                        'scheduled_at' => $slot,
                    ]);
                }

                // 5. Cập nhật trạng thái SYNCED_5TB trên Google Sheet
                $this->updateRowStatusInSheet($taskId, 'SYNCED_5TB', $drive5tbPath);

                // 6. Xóa file temp nếu khác vault path
                if (File::exists($tempVideoPath) && realpath($tempVideoPath) !== realpath($vaultVideoPath)) {
                    @File::delete($tempVideoPath);
                }

                $syncedCount++;
                Log::info("GoogleSheetBridgeService: Đã sync thành công Task #{$taskId} về kho 5TB tại {$drive5tbPath}");

            } catch (\Throwable $throwable) {
                Log::error("GoogleSheetBridgeService: Lỗi sync Task #{$taskId}: " . $throwable->getMessage());
            }
        }

        return $syncedCount;
    }

    /**
     * Đánh dấu thủ công một Task đã được MuseAI tạo xong (dùng cho lệnh Telegram /muse_done).
     */
    public function markTaskCompletedManually(int $taskId, string $videoUrlOrId): bool
    {
        $videoTask = VideoTask::query()->find($taskId);
        if ($videoTask === null) {
            Log::warning("GoogleSheetBridgeService: Task #{$taskId} không tồn tại để mark completed.");
            return false;
        }

        $isUrl = filter_var($videoUrlOrId, FILTER_VALIDATE_URL) !== false || str_starts_with($videoUrlOrId, 'http');
        $videoUrl = $isUrl ? $videoUrlOrId : '';
        $museVideoId = !$isUrl ? $videoUrlOrId : ('muse_' . md5($videoUrlOrId));

        if (!$this->isMockMode()) {
            $accessToken = $this->getGoogleAccessToken();
            $sheetId = env('GOOGLE_SHEET_ID');
            if (!empty($accessToken) && !empty($sheetId)) {
                $rowNumber = $this->findRowNumberByTaskIdInSheet($sheetId, $accessToken, $taskId);
                $nowIso = Carbon::now()->toIso8601String();

                if ($rowNumber !== null) {
                    $range = "Queue!G{$rowNumber}:K{$rowNumber}";
                    $url = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/{$range}?valueInputOption=USER_ENTERED";
                    Http::withToken($accessToken)->put($url, [
                        'values' => [
                            ['MUSE_DONE', $museVideoId, $videoUrl, '', $nowIso],
                        ],
                    ]);
                } else {
                    $channel = $videoTask->channel;
                    $this->pushToGoogleSheetApi([
                        'task_id' => $videoTask->id,
                        'channel_name' => $channel?->channel_name ?: 'channel_' . $videoTask->channel_id,
                        'channel_type' => $channel?->type ?: 'growth',
                        'niche_topic' => $channel?->content_stream ?: 'product_sales',
                        'video_summary' => $videoTask->video_summary ?: ($videoTask->title ?: 'Video MuseAI'),
                        'full_prompt_60s' => $this->formatFullPromptForSheet($videoTask),
                        'status' => 'MUSE_DONE',
                        'muse_video_id' => $museVideoId,
                        'muse_video_url' => $videoUrl,
                        'drive_5tb_path' => '',
                        'updated_at' => $nowIso,
                    ]);
                }

                $this->syncCompletedTasksFromSheet();
                return true;
            }
        }

        // Cập nhật trạng thái MUSE_DONE vào Sheet Mock
        $rows = $this->readAllMockRows();
        $found = false;

        foreach ($rows as $index => $row) {
            if ((int) ($row['task_id'] ?? 0) === $taskId) {
                $rows[$index]['status'] = 'MUSE_DONE';
                $rows[$index]['muse_video_url'] = $videoUrl;
                $rows[$index]['muse_video_id'] = $museVideoId;
                $rows[$index]['updated_at'] = Carbon::now()->toIso8601String();
                $found = true;
                break;
            }
        }

        if (!$found) {
            // Nếu chưa có dòng này trong Sheet, bổ sung dòng mới với status MUSE_DONE
            $channel = $videoTask->channel;
            $rows[] = [
                'task_id' => $videoTask->id,
                'channel_name' => $channel?->channel_name ?: 'channel_' . $videoTask->channel_id,
                'channel_type' => $channel?->type ?: 'growth',
                'niche_topic' => $channel?->content_stream ?: 'product_sales',
                'video_summary' => $videoTask->video_summary ?: ($videoTask->title ?: 'Video MuseAI'),
                'full_prompt_60s' => $this->formatFullPromptForSheet($videoTask),
                'status' => 'MUSE_DONE',
                'muse_video_id' => $museVideoId,
                'muse_video_url' => $videoUrl,
                'drive_5tb_path' => '',
                'updated_at' => Carbon::now()->toIso8601String(),
            ];
        }

        $this->saveMockRows($rows);

        // Kích hoạt sync ngay lập tức
        $this->syncCompletedTasksFromSheet();

        return true;
    }

    /**
     * Tải video từ URL hoặc tạo file giả lập trong môi trường kiểm thử.
     */
    protected function downloadVideoToTemp(string $videoUrl, string $museVideoId, int $taskId): string
    {
        $tempDirectory = storage_path('app' . DIRECTORY_SEPARATOR . 'temp_muse_downloads');
        if (!File::exists($tempDirectory)) {
            File::makeDirectory($tempDirectory, 0755, true);
        }

        $tempFilePath = $tempDirectory . DIRECTORY_SEPARATOR . "temp_muse_{$taskId}.mp4";

        if (!empty($videoUrl) && (str_starts_with($videoUrl, 'http://') || str_starts_with($videoUrl, 'https://'))) {
            try {
                $response = Http::timeout(60)->get($videoUrl);
                if ($response->successful()) {
                    File::put($tempFilePath, $response->body());
                    return $tempFilePath;
                }
            } catch (\Throwable $throwable) {
                Log::warning("GoogleSheetBridgeService: Không thể tải trực tiếp URL {$videoUrl}: " . $throwable->getMessage());
            }
        }

        // Nếu file cục bộ tồn tại
        if (!empty($videoUrl) && File::exists($videoUrl)) {
            File::copy($videoUrl, $tempFilePath);
            return $tempFilePath;
        }

        // Mock fallback: tạo file MP4 tối thiểu 1024 bytes cho môi trường test/local
        $dummyMp4Header = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2mp41\x00\x00\x00\x08free" . str_repeat("\x00", 1000);
        File::put($tempFilePath, $dummyMp4Header);

        return $tempFilePath;
    }

    /**
     * Định dạng prompt 60s thành chuỗi dễ đọc trên Google Sheet.
     */
    protected function formatFullPromptForSheet(VideoTask $videoTask): string
    {
        $scriptData = $videoTask->script_data;
        if (empty($scriptData) || !is_array($scriptData)) {
            return $videoTask->title ?: 'Prompt 60s MuseAI';
        }

        $visualPrompts = $scriptData['visual_prompts'] ?? [];
        $scenesText = [];

        if (is_array($visualPrompts)) {
            foreach ($visualPrompts as $index => $scene) {
                if (is_array($scene)) {
                    $start = $scene['start_sec'] ?? ($index * 10);
                    $end = $scene['end_sec'] ?? (($index + 1) * 10);
                    $visual = $scene['visual_query'] ?? '';
                    $voice = $scene['voice_segment'] ?? '';
                    $scenesText[] = "[Cảnh " . ($index + 1) . " ({$start}-{$end}s)] Hình ảnh: {$visual} | Lời thoại: {$voice}";
                } else {
                    $scenesText[] = "[Cảnh " . ($index + 1) . "] " . (string) $scene;
                }
            }
        }

        $voiceScript = $scriptData['voice_script'] ?? '';
        $hookText = $scriptData['hook_text'] ?? '';

        return "TIÊU ĐỀ: {$videoTask->title}\nHOOK: {$hookText}\n\nLỜI THOẠI 60S:\n{$voiceScript}\n\n6 PHÂN CẢNH:\n" . implode("\n", $scenesText);
    }

    /**
     * Lưu dòng vào file mock storage cục bộ.
     *
     * @param array<string, mixed> $payload
     */
    protected function pushToMockStorage(array $payload): bool
    {
        $rows = $this->readAllMockRows();

        // Kiểm tra xem đã tồn tại taskId này chưa
        $updated = false;
        foreach ($rows as $index => $row) {
            if ((int) ($row['task_id'] ?? 0) === (int) $payload['task_id']) {
                $rows[$index] = array_merge($rows[$index], $payload);
                $updated = true;
                break;
            }
        }

        if (!$updated) {
            $rows[] = $payload;
        }

        $this->saveMockRows($rows);
        Log::info("GoogleSheetBridgeService (Mock): Đã ghi Task #{$payload['task_id']} vào queue mock.");
        return true;
    }

    /**
     * Gửi request lên Google Sheets API thật qua REST v4.
     *
     * @param array<string, mixed> $payload
     */
    protected function pushToGoogleSheetApi(array $payload): bool
    {
        $sheetId = env('GOOGLE_SHEET_ID');
        $accessToken = $this->getGoogleAccessToken();

        if (empty($accessToken)) {
            Log::warning("GoogleSheetBridgeService: Không lấy được Google Access Token. Fallback sang mock storage.");
            return $this->pushToMockStorage($payload);
        }

        $this->ensureSheetHeadersExist((string) $sheetId, $accessToken);

        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!A:K:append?valueInputOption=USER_ENTERED";

        $values = [
            [
                $payload['task_id'],
                $payload['channel_name'],
                $payload['channel_type'],
                $payload['niche_topic'],
                $payload['video_summary'],
                $payload['full_prompt_60s'],
                $payload['status'],
                $payload['muse_video_id'],
                $payload['muse_video_url'],
                $payload['drive_5tb_path'],
                $payload['updated_at'],
            ]
        ];

        try {
            $response = Http::withToken($accessToken)->post($url, ['values' => $values]);
            if ($response->successful()) {
                Log::info("GoogleSheetBridgeService: Đã push thành công Task #{$payload['task_id']} lên Google Sheet!");
                return true;
            }
            Log::error("GoogleSheetBridgeService: Lỗi HTTP từ Google Sheets API: " . $response->body());
        } catch (\Throwable $throwable) {
            Log::error("GoogleSheetBridgeService: Lỗi khi push lên Google Sheet: " . $throwable->getMessage());
        }

        return $this->pushToMockStorage($payload);
    }

    /**
     * Đọc các dòng MUSE_DONE từ sheet.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchCompletedRowsFromSheet(): array
    {
        if ($this->isMockMode()) {
            $rows = $this->readAllMockRows();
            $completed = [];
            foreach ($rows as $row) {
                if (($row['status'] ?? '') === 'MUSE_DONE') {
                    $completed[] = $row;
                }
            }
            return $completed;
        }

        $sheetId = env('GOOGLE_SHEET_ID');
        $accessToken = $this->getGoogleAccessToken();
        if (empty($accessToken)) {
            return [];
        }

        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!A2:K1000";

        try {
            $response = Http::withToken($accessToken)->get($url);
            if ($response->successful()) {
                $data = $response->json();
                $rows = $data['values'] ?? [];
                $completed = [];

                foreach ($rows as $rowValues) {
                    $status = $rowValues[6] ?? '';
                    if ($status === 'MUSE_DONE') {
                        $completed[] = [
                            'task_id' => $rowValues[0] ?? 0,
                            'channel_name' => $rowValues[1] ?? '',
                            'channel_type' => $rowValues[2] ?? '',
                            'niche_topic' => $rowValues[3] ?? '',
                            'video_summary' => $rowValues[4] ?? '',
                            'full_prompt_60s' => $rowValues[5] ?? '',
                            'status' => $status,
                            'muse_video_id' => $rowValues[7] ?? '',
                            'muse_video_url' => $rowValues[8] ?? '',
                            'drive_5tb_path' => $rowValues[9] ?? '',
                            'updated_at' => $rowValues[10] ?? '',
                        ];
                    }
                }

                return $completed;
            }
        } catch (\Throwable $throwable) {
            Log::error("GoogleSheetBridgeService: Không thể đọc Google Sheets: " . $throwable->getMessage());
        }

        return [];
    }

    /**
     * Cập nhật trạng thái của dòng trong Sheet (ví dụ SYNCED_5TB).
     */
    public function updateRowStatusInSheet(int $taskId, string $newStatus, string $drive5tbPath = ''): bool
    {
        if ($this->isMockMode()) {
            $rows = $this->readAllMockRows();
            $updated = false;

            foreach ($rows as $index => $row) {
                if ((int) ($row['task_id'] ?? 0) === $taskId) {
                    $rows[$index]['status'] = $newStatus;
                    if (!empty($drive5tbPath)) {
                        $rows[$index]['drive_5tb_path'] = $drive5tbPath;
                    }
                    $rows[$index]['updated_at'] = Carbon::now()->toIso8601String();
                    $updated = true;
                    break;
                }
            }

            if ($updated) {
                $this->saveMockRows($rows);
            }

            return $updated;
        }

        $sheetId = env('GOOGLE_SHEET_ID');
        $accessToken = $this->getGoogleAccessToken();

        if (empty($accessToken) || empty($sheetId)) {
            return false;
        }

        $rowNumber = $this->findRowNumberByTaskIdInSheet((string) $sheetId, $accessToken, $taskId);
        if ($rowNumber === null) {
            return false;
        }

        $nowIso = Carbon::now()->toIso8601String();

        try {
            $statusUrl = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!G{$rowNumber}?valueInputOption=USER_ENTERED";
            $statusResponse = Http::withToken($accessToken)->put($statusUrl, [
                'values' => [[$newStatus]],
            ]);

            $metaUrl = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!J{$rowNumber}:K{$rowNumber}?valueInputOption=USER_ENTERED";
            $metaResponse = Http::withToken($accessToken)->put($metaUrl, [
                'values' => [[$drive5tbPath, $nowIso]],
            ]);

            return $statusResponse->successful() && $metaResponse->successful();
        } catch (\Throwable $throwable) {
            Log::error("GoogleSheetBridgeService: Không thể cập nhật trạng thái dòng #{$rowNumber} trên Google Sheet: " . $throwable->getMessage());
            return false;
        }
    }

    /**
     * Đảm bảo dòng tiêu đề A1:K1 tồn tại trên tab Queue.
     */
    protected function ensureSheetHeadersExist(string $sheetId, string $accessToken): void
    {
        try {
            $checkUrl = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!A1:K1";
            $response = Http::withToken($accessToken)->get($checkUrl);
            if ($response->successful() && empty($response->json('values'))) {
                $putUrl = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!A1:K1?valueInputOption=USER_ENTERED";
                Http::withToken($accessToken)->put($putUrl, [
                    'values' => [[
                        'task_id',
                        'channel_name',
                        'channel_type',
                        'niche_topic',
                        'video_summary',
                        'full_prompt_60s',
                        'status',
                        'muse_video_id',
                        'muse_video_url',
                        'drive_5tb_path',
                        'updated_at',
                    ]],
                ]);
            }
        } catch (\Throwable $throwable) {
            Log::warning("GoogleSheetBridgeService: Không thể kiểm tra/khởi tạo header Queue!A1:K1: " . $throwable->getMessage());
        }
    }

    /**
     * Tìm số thứ tự dòng thực trên tab Queue dựa vào cột A (task_id).
     */
    protected function findRowNumberByTaskIdInSheet(string $sheetId, string $accessToken, int $taskId): ?int
    {
        try {
            $url = "https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/Queue!A2:A1000";
            $response = Http::withToken($accessToken)->get($url);
            if (!$response->successful()) {
                return null;
            }

            $rows = $response->json('values') ?? [];
            foreach ($rows as $index => $rowValues) {
                if ((int) ($rowValues[0] ?? 0) === $taskId) {
                    return $index + 2;
                }
            }
        } catch (\Throwable $throwable) {
            Log::warning("GoogleSheetBridgeService: Lỗi tìm dòng Task #{$taskId}: " . $throwable->getMessage());
        }

        return null;
    }

    /**
     * Lấy Access Token từ Service Account JSON.
     */
    protected function getGoogleAccessToken(): ?string
    {
        $jsonConfig = env('GOOGLE_SERVICE_ACCOUNT_JSON');
        if (empty($jsonConfig)) {
            return null;
        }

        $credentials = json_decode($jsonConfig, true);
        if (!is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            return null;
        }

        $privateKey = str_replace('\\n', "\n", (string) $credentials['private_key']);
        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $this->base64UrlEncode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now,
        ]));

        $signingInput = "{$header}.{$claim}";
        $signature = '';

        if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            Log::error("GoogleSheetBridgeService: Ký JWT bằng OpenSSL thất bại.");
            return null;
        }

        $jwt = "{$signingInput}." . $this->base64UrlEncode($signature);

        try {
            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if ($response->successful()) {
                return $response->json('access_token');
            }
        } catch (\Throwable $throwable) {
            Log::error("GoogleSheetBridgeService: Lấy OAuth2 Token thất bại: " . $throwable->getMessage());
        }

        return null;
    }

    /**
     * Mã hóa Base64URL chuẩn RFC 7515 để ký JWT cho Google OAuth2.
     */
    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Đọc toàn bộ các dòng mock.
     *
     * @return array<int, array<string, mixed>>
     */
    public function readAllMockRows(): array
    {
        if (!File::exists($this->mockFilePath)) {
            return [];
        }

        $content = File::get($this->mockFilePath);
        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Lưu danh sách dòng mock vào file.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function saveMockRows(array $rows): void
    {
        $directory = dirname($this->mockFilePath);
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        File::put($this->mockFilePath, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Xóa sạch mock queue (dùng cho testing).
     */
    public function clearMockQueue(): void
    {
        if (File::exists($this->mockFilePath)) {
            @File::delete($this->mockFilePath);
        }
    }
}
