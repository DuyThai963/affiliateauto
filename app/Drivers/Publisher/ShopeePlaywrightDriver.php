<?php

namespace App\Drivers\Publisher;

use App\Core\Contracts\PublisherDriverInterface;
use App\Core\DTOs\PublishPayloadDto;
use App\Models\Channel;
use App\Models\VideoTask;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;

class ShopeePlaywrightDriver implements PublisherDriverInterface
{
    /**
     * Xuất bản video lên Shopee Video bằng Playwright.
     */
    public function publish(PublishPayloadDto $payloadDto): bool
    {
        $task = VideoTask::query()->with(['channel', 'product'])->find($payloadDto->taskId);
        $channel = $task?->channel ?? Channel::query()->find($payloadDto->channelId);

        if ($channel === null) {
            throw new RuntimeException("Không tìm thấy kênh hợp lệ cho Task #{$payloadDto->taskId}");
        }

        $sessionManager = app(\App\Services\SessionManagerService::class);
        $absoluteProfilePath = $sessionManager->resolveProfilePath($channel);
        if (!File::exists($absoluteProfilePath)) {
            File::makeDirectory($absoluteProfilePath, 0755, true);
        }
        $sessionManager->ensureStorageStateOnDisk($channel);

        $scriptPath = base_path('scripts/shopee_publisher.js');
        $videoFilePath = $payloadDto->videoFilePath;

        if (!File::exists($videoFilePath)) {
            throw new RuntimeException("File video không tồn tại trên đĩa: {$videoFilePath}");
        }

        $scriptAndArgs = [
            $scriptPath,
            '--profile-path',
            $absoluteProfilePath,
            '--video-path',
            $videoFilePath,
            '--caption',
            $payloadDto->caption,
            '--hashtags',
            $payloadDto->hashtags,
            '--channel-type',
            $channel->type,
            '--task-id',
            (string) $payloadDto->taskId,
        ];

        if ($channel->type === 'affiliate' && !empty($payloadDto->productName)) {
            $scriptAndArgs[] = '--product-name';
            $scriptAndArgs[] = $payloadDto->productName;
        }

        Log::info("ShopeePlaywrightDriver: Bắt đầu chạy tiến trình đăng video cho Task #{$payloadDto->taskId} (Kênh: {$channel->channel_name})");

        $process = $sessionManager->buildNodeProcess($scriptAndArgs, 300);

        $process->run();

        $output = trim($process->getOutput());
        $errorOutput = trim($process->getErrorOutput());

        Log::info("ShopeePlaywrightDriver: Output từ Playwright: {$output}");

        $resultJson = null;
        if (preg_match('/\{.*"status".*\}/s', $output, $matches)) {
            $resultJson = json_decode($matches[0], true);
        }

        if ($resultJson === null) {
            Log::error("ShopeePlaywrightDriver: Không parse được JSON từ script: {$output} | Error: {$errorOutput}");
            throw new RuntimeException("Tiến trình Playwright Shopee thất bại mà không trả về trạng thái hợp lệ.");
        }

        $status = $resultJson['status'] ?? 'failed';

        if ($status === 'captcha_detected') {
            $screenshot = $resultJson['screenshot'] ?? null;
            $channel->update(['status' => 'needs_relogin']);
            throw new RuntimeException("Phát hiện Captcha Shopee Video yêu cầu xác minh danh tính thủ công! Ảnh chụp màn hình: {$screenshot}");
        }

        if ($status === 'needs_relogin') {
            $channel->update(['status' => 'needs_relogin']);
            throw new RuntimeException("Phiên đăng nhập Shopee của kênh {$channel->channel_name} đã hết hạn. Vui lòng đăng nhập lại.");
        }

        if ($status === 'success') {
            Log::info("ShopeePlaywrightDriver: Xuất bản video thành công lên Shopee Video cho Task #{$payloadDto->taskId}!");
            return true;
        }

        $errorMessage = $resultJson['error'] ?? 'Lỗi không xác định khi đăng video Shopee.';
        throw new RuntimeException("Lỗi đăng video Shopee: {$errorMessage}");
    }
}

