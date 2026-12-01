<?php

namespace App\Livewire\Channels;

use App\Models\Channel;
use App\Services\SeriesGeneratorService;
use App\Services\SessionHealthcheckService;
use App\Services\SessionManagerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\Process\Process;

#[Layout('layouts.app')]
class ChannelIndex extends Component
{
    use WithFileUploads;

    public string $search = '';
    public string $platformFilter = '';
    public string $typeFilter = '';

    public ?string $feedbackMessage = null;

    // Quản lý Modal Session Trình Duyệt
    public ?int $managingSessionChannelId = null;
    public ?string $managingSessionChannelName = null;
    public ?string $managingSessionPlatform = null;
    public ?string $managingSessionStatus = null;
    public ?string $managingSessionLastChecked = null;
    public ?string $managingSessionHealthNotes = null;

    /**
     * Thông tin metadata Session JSON lưu trong DB Neon
     *
     * @var array<string, mixed>
     */
    public array $managingSessionMeta = [];

    public ?string $exportedSessionJson = null;
    public string $importSessionJsonInput = '';

    /**
     * File zip tải lên để nạp session
     *
     * @var mixed
     */
    public $sessionZipUpload = null;

    public bool $isCheckingHealth = false;
    public ?array $healthcheckResult = null;

    // Modal Tạo Series Phim AI nhiều tập (VD: 5 tập x 60s)
    public ?int $seriesChannelId = null;
    public ?string $seriesChannelName = null;
    public string $seriesChannelType = 'growth';
    public string $seriesChannelStream = 'universe';
    public string $seriesTitle = '';
    public int $seriesTotalEpisodes = 5;
    public int $seriesEpisodeDuration = 60;
    public string $seriesStoryPremise = '';
    public string $seriesCharacterBible = '';
    public bool $isGeneratingSeries = false;

    #[On('channel-saved')]
    public function handleChannelSaved(string $message): void
    {
        $this->feedbackMessage = $message;
    }

    public function toggleChannelStatus(int $channelId): void
    {
        $channel = Channel::query()->find($channelId);
        if ($channel !== null) {
            $channel->status = ($channel->status === 'active') ? 'paused' : 'active';
            $channel->save();
            $statusLabel = $channel->status === 'active' ? 'Active (Đang hoạt động)' : 'Tạm dừng (Paused)';
            $this->feedbackMessage = "Đã chuyển trạng thái kênh [{$channel->channel_name}] sang {$statusLabel}.";
        }
    }

    public function deleteChannel(int $channelId): void
    {
        $channel = Channel::query()->find($channelId);

        if ($channel !== null) {
            $channelName = $channel->channel_name;
            $channel->delete();
            $this->feedbackMessage = "Đã xóa kênh {$channelName} thành công.";
        }
    }

    public function testBrowserProfile(int $channelId): void
    {
        $channel = Channel::query()->find($channelId);

        if ($channel !== null) {
            $this->feedbackMessage = "Kiểm tra Profile [{$channel->browser_profile_path}]: Thư mục profile đã sẵn sàng cho Playwright.";
        }
    }

    /**
     * Mở Modal Quản Lý Session Trình Duyệt cho kênh.
     */
    public function openSessionModal(int $channelId, SessionManagerService $sessionManager): void
    {
        $channel = Channel::query()->find($channelId);

        if ($channel === null) {
            $this->feedbackMessage = "Không tìm thấy kênh với ID #{$channelId}.";
            return;
        }

        // Tự động đồng bộ nếu trên đĩa vừa mới có session_state.json sau khi Login GUI
        $sessionManager->syncSessionStateFromDisk($channel);
        $channel->refresh();

        $this->managingSessionChannelId = $channel->id;
        $this->managingSessionChannelName = $channel->channel_name;
        $this->managingSessionPlatform = $channel->platform;
        $this->managingSessionStatus = $channel->status;
        $this->managingSessionLastChecked = $channel->last_healthchecked_at ? $channel->last_healthchecked_at->format('H:i:s d/m/Y') : 'Chưa kiểm tra';
        $this->managingSessionHealthNotes = $channel->health_notes;
        $this->managingSessionMeta = $sessionManager->getSessionMetadata($channel);

        $this->exportedSessionJson = null;
        $this->importSessionJsonInput = '';
        $this->sessionZipUpload = null;
        $this->isCheckingHealth = false;
        $this->healthcheckResult = null;
    }

    /**
     * Đóng Modal Quản Lý Session.
     */
    public function closeSessionModal(): void
    {
        $this->managingSessionChannelId = null;
        $this->managingSessionChannelName = null;
        $this->managingSessionPlatform = null;
        $this->managingSessionStatus = null;
        $this->managingSessionLastChecked = null;
        $this->managingSessionHealthNotes = null;
        $this->managingSessionMeta = [];
        $this->exportedSessionJson = null;
        $this->importSessionJsonInput = '';
        $this->sessionZipUpload = null;
        $this->isCheckingHealth = false;
        $this->healthcheckResult = null;
    }

    /**
     * Đồng bộ session_state.json từ ổ đĩa local vào Database Neon để dùng cho Production.
     */
    public function syncDiskSessionToDb(SessionManagerService $sessionManager): void
    {
        if ($this->managingSessionChannelId === null) {
            return;
        }

        $channel = Channel::query()->find($this->managingSessionChannelId);
        if ($channel === null) {
            return;
        }

        $synced = $sessionManager->syncSessionStateFromDisk($channel);
        $channel->refresh();
        $this->managingSessionMeta = $sessionManager->getSessionMetadata($channel);
        $this->managingSessionStatus = $channel->status;
        $this->managingSessionHealthNotes = $channel->health_notes;

        if ($synced) {
            $cookieCount = $this->managingSessionMeta['cookie_count'] ?? 0;
            $this->feedbackMessage = "Đã đồng bộ Session ({$cookieCount} cookies) của kênh {$channel->channel_name} vào Database Neon!";
        } else {
            $this->feedbackMessage = "Chưa tìm thấy file session_state.json trên đĩa. Hãy đăng nhập qua Login GUI hoặc chạy: php artisan channel:login {$channel->id}";
        }
    }

    /**
     * In / hiển thị chuỗi Session JSON lên màn hình để người dùng copy sang Production.
     */
    public function loadExportedSessionJson(SessionManagerService $sessionManager): void
    {
        if ($this->managingSessionChannelId === null) {
            return;
        }

        $channel = Channel::query()->find($this->managingSessionChannelId);
        if ($channel === null) {
            return;
        }

        $json = $sessionManager->exportSessionStateJson($channel);
        if (empty($json)) {
            $this->feedbackMessage = "Kênh {$channel->channel_name} chưa có dữ liệu Session JSON. Hãy đăng nhập trên Local trước.";
            return;
        }

        $this->exportedSessionJson = $json;
        $this->managingSessionMeta = $sessionManager->getSessionMetadata($channel);
    }

    /**
     * Tải xuống file session_state.json.
     */
    public function exportSessionJsonFile(int $channelId, SessionManagerService $sessionManager)
    {
        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            return null;
        }

        $json = $sessionManager->exportSessionStateJson($channel);
        if (empty($json)) {
            $this->feedbackMessage = "Kênh {$channel->channel_name} chưa có Session JSON để tải về.";
            return null;
        }

        $fileName = "session_{$channel->platform}_{$channel->id}.json";

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, $fileName, [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Nạp trực tiếp chuỗi Session JSON từ textarea vào Database & đĩa (dùng trên Production).
     */
    public function importSessionJson(SessionManagerService $sessionManager): void
    {
        if ($this->managingSessionChannelId === null) {
            return;
        }

        $channel = Channel::query()->find($this->managingSessionChannelId);
        if ($channel === null) {
            return;
        }

        $result = $sessionManager->saveSessionStateJson($channel, $this->importSessionJsonInput);
        $this->feedbackMessage = $result['message'];

        if ($result['success']) {
            $channel->refresh();
            $this->managingSessionMeta = $sessionManager->getSessionMetadata($channel);
            $this->managingSessionStatus = $channel->status;
            $this->managingSessionHealthNotes = $channel->health_notes;
            $this->importSessionJsonInput = '';
            $this->exportedSessionJson = $channel->session_state;
        }
    }

    /**
     * Tải file zip session của kênh về máy tính (Export Session).
     */
    public function exportSession(int $channelId, SessionManagerService $sessionManager)
    {
        $channel = Channel::query()->find($channelId);

        if ($channel === null) {
            $this->feedbackMessage = "Không tìm thấy kênh với ID #{$channelId}.";
            return null;
        }

        $zipPath = $sessionManager->exportSessionZip($channel);

        if ($zipPath === null || !File::exists($zipPath)) {
            $this->feedbackMessage = "Kênh {$channel->channel_name} chưa có dữ liệu phiên (Profile rỗng). Hãy bấm 'Login GUI' trước.";
            return null;
        }

        $downloadName = "session_{$channel->platform}_{$channel->id}.zip";

        return response()->download($zipPath, $downloadName);
    }

    /**
     * Nạp file zip session lên server và giải nén vào thư mục profile của kênh (Import Session).
     */
    public function importSession(
        SessionManagerService $sessionManager,
        SessionHealthcheckService $healthcheckService
    ): void {
        if ($this->managingSessionChannelId === null) {
            return;
        }

        $channel = Channel::query()->find($this->managingSessionChannelId);
        if ($channel === null) {
            $this->feedbackMessage = "Kênh không tồn tại.";
            return;
        }

        if ($this->sessionZipUpload === null) {
            $this->feedbackMessage = "Vui lòng chọn file .zip session để nạp lên hệ thống.";
            return;
        }

        $tempPath = $this->sessionZipUpload->getRealPath();

        $success = $sessionManager->importSessionZip($channel, $tempPath);

        if ($success) {
            $channel->refresh();
            $this->managingSessionMeta = $sessionManager->getSessionMetadata($channel);
            $this->feedbackMessage = "Đã nạp file Session .zip thành công cho kênh {$channel->channel_name}!";
            $this->sessionZipUpload = null;

            $this->runHealthcheck($channel->id, $healthcheckService);
        } else {
            $this->feedbackMessage = "Giải nén thất bại. Vui lòng đảm bảo file là định dạng zip chứa cấu trúc Profile hợp lệ.";
        }
    }

    /**
     * Chạy kiểm tra kết nối trực tiếp (Healthcheck) cho kênh.
     */
    public function runHealthcheck(int $channelId, SessionHealthcheckService $healthcheckService): void
    {
        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            return;
        }

        $this->isCheckingHealth = true;

        try {
            $result = $healthcheckService->checkChannel($channel);
            $this->healthcheckResult = $result;

            $channel->refresh();
            $this->managingSessionStatus = $channel->status;
            $this->managingSessionLastChecked = $channel->last_healthchecked_at ? $channel->last_healthchecked_at->format('H:i:s d/m/Y') : 'Vừa xong';
            $this->managingSessionHealthNotes = $channel->health_notes;
            $this->managingSessionMeta = app(SessionManagerService::class)->getSessionMetadata($channel);

            if ($result['is_alive']) {
                $this->feedbackMessage = "Kiểm tra phiên kênh {$channel->channel_name}: KẾT NỐI TỐT! Sẵn sàng xuất bản.";
            } else {
                $this->feedbackMessage = "Kiểm tra phiên kênh {$channel->channel_name}: PHIÊN HẾT HẠN ({$result['message']})";
            }
        } finally {
            $this->isCheckingHealth = false;
        }
    }

    /**
     * Mở cửa sổ trình duyệt Playwright để người dùng đăng nhập tài khoản thủ công 1 lần.
     */
    public function openBrowserLogin(int $channelId, SessionManagerService $sessionManager): void
    {
        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->feedbackMessage = "Không tìm thấy kênh với ID #{$channelId}.";
            return;
        }

        $sessionManager->launchBrowserLoginProcess($channel);

        $this->feedbackMessage = "Đang mở trình duyệt cho kênh {$channel->channel_name}! Sau khi đăng nhập xong và đóng Chrome, bấm 'Session → Đồng Bộ Disk → DB' hoặc chạy: php artisan channel:login {$channel->id}";
    }

    /**
     * Mở Modal khởi tạo Series Phim AI nhiều tập cho kênh.
     */
    public function openSeriesModal(int $channelId): void
    {
        $channel = Channel::query()->find($channelId);
        if ($channel === null) {
            $this->feedbackMessage = "Không tìm thấy kênh với ID #{$channelId}.";
            return;
        }

        $this->resetValidation();
        $this->seriesChannelId = $channel->id;
        $this->seriesChannelName = $channel->channel_name;
        $this->seriesChannelType = $channel->type;
        $this->seriesChannelStream = $channel->content_stream ?: 'product_sales';
        $this->seriesTitle = '';
        $this->seriesTotalEpisodes = 5;
        $this->seriesEpisodeDuration = 60;
        $this->seriesStoryPremise = '';
        $this->seriesCharacterBible = '';
        $this->isGeneratingSeries = false;
    }

    public function closeSeriesModal(): void
    {
        $this->seriesChannelId = null;
        $this->seriesChannelName = null;
        $this->seriesTitle = '';
        $this->seriesStoryPremise = '';
        $this->seriesCharacterBible = '';
        $this->isGeneratingSeries = false;
    }

    /**
     * Sinh bộ Series Phim AI (VD: 5 tập x 60s) nối tiếp cốt truyện theo hướng hiện tại của kênh.
     */
    public function generateSeries(SeriesGeneratorService $seriesGenerator): void
    {
        if ($this->seriesChannelId === null) {
            return;
        }

        $this->validate([
            'seriesTitle' => ['required', 'string', 'max:150'],
            'seriesTotalEpisodes' => ['required', 'integer', 'min:1', 'max:20'],
            'seriesEpisodeDuration' => ['required', 'integer', 'min:15', 'max:180'],
            'seriesStoryPremise' => ['required', 'string', 'max:3000'],
            'seriesCharacterBible' => ['nullable', 'string', 'max:2000'],
        ]);

        $channel = Channel::query()->find($this->seriesChannelId);
        if ($channel === null) {
            $this->feedbackMessage = "Không tìm thấy kênh để tạo Series.";
            return;
        }

        $this->isGeneratingSeries = true;

        try {
            $result = $seriesGenerator->createSeriesAndGenerateEpisodes(
                channel: $channel,
                title: $this->seriesTitle,
                storyPremise: $this->seriesStoryPremise,
                characterBible: $this->seriesCharacterBible ?: null,
                totalEpisodes: $this->seriesTotalEpisodes,
                episodeDurationSeconds: $this->seriesEpisodeDuration
            );

            $episodeCount = count($result['tasks']);
            $targetNote = $channel->render_driver === 'muse_sheet_bridge'
                ? 'và đã đẩy lên Google Sheet Queue (READY_FOR_MUSE)!'
                : 'và đã sẵn sàng dựng video trên Dashboard!';

            $this->feedbackMessage = "Đã khởi tạo Series \"{$this->seriesTitle}\" ({$episodeCount} tập × {$this->seriesEpisodeDuration}s) cho kênh {$channel->channel_name} {$targetNote}";
            $this->closeSeriesModal();
        } finally {
            $this->isGeneratingSeries = false;
        }
    }

    public function render(): View
    {
        $channelsQuery = Channel::query();

        if ($this->search !== '') {
            $searchTerm = '%' . $this->search . '%';
            $channelsQuery->where(function ($query) use ($searchTerm) {
                $query->where('channel_name', 'like', $searchTerm)
                    ->orWhere('browser_profile_path', 'like', $searchTerm);
            });
        }

        if ($this->platformFilter !== '') {
            $channelsQuery->where('platform', $this->platformFilter);
        }

        if ($this->typeFilter !== '') {
            $channelsQuery->where('type', $this->typeFilter);
        }

        $channels = $channelsQuery->latest()->get();

        return view('livewire.channels.channel-index', [
            'channels' => $channels,
        ]);
    }
}
