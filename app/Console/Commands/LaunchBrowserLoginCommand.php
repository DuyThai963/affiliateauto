<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\SessionManagerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class LaunchBrowserLoginCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'channel:login {channel_id : ID của kênh cần đăng nhập} {--export-only : Chỉ trích xuất Session JSON từ profile hiện có} {--print : In toàn bộ Session JSON ra terminal sau khi lưu}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mở trình duyệt Playwright để đăng nhập tài khoản TikTok/Shopee, lưu profile và đồng bộ Session JSON vào DB';

    /**
     * Execute the console command.
     */
    public function handle(SessionManagerService $sessionManager): int
    {
        $channelId = (int) $this->argument('channel_id');
        $channel = Channel::query()->find($channelId);

        if ($channel === null) {
            $this->error("Không tìm thấy kênh với ID: {$channelId}");
            return Command::FAILURE;
        }

        $platform = strtolower($channel->platform);
        $absoluteProfilePath = $sessionManager->resolveProfilePath($channel);

        if (!File::exists($absoluteProfilePath)) {
            File::makeDirectory($absoluteProfilePath, 0755, true);
        }

        $exportOnly = (bool) $this->option('export-only');
        $printState = (bool) $this->option('print');

        $this->info("==================================================================");
        $this->info(" ĐĂNG NHẬP & XUẤT SESSION ĐỒNG BỘ PRODUCTION (AFFILIATEAUTO)");
        $this->info(" Kênh: {$channel->channel_name} (#{$channel->id}) | Nền tảng: " . strtoupper($platform));
        $this->info(" Thư mục lưu phiên: {$absoluteProfilePath}");
        $this->info("==================================================================");

        if (!$exportOnly) {
            $this->comment("Đang khởi chạy trình duyệt... Hãy thao tác đăng nhập trực tiếp trên cửa sổ vừa mở.");
            $this->comment("Sau khi đăng nhập và hoàn thành OTP/Captcha, HÃY ĐÓNG TRÌNH DUYỆT để lưu phiên.");
        }

        $scriptPath = base_path('scripts/open_browser_login.js');
        $scriptArgs = [
            $scriptPath,
            '--platform',
            $platform,
            '--profile-path',
            $absoluteProfilePath,
        ];

        if ($exportOnly) {
            $scriptArgs[] = '--export-only';
        }
        if ($printState) {
            $scriptArgs[] = '--print-state';
        }

        $process = $sessionManager->buildNodeProcess($scriptArgs, 1800);

        $process->run(function (string $type, string $buffer) {
            $this->output->write($buffer);
        });

        if ($process->isSuccessful()) {
            $synced = $sessionManager->syncSessionStateFromDisk($channel);
            $channel->refresh();
            $meta = $sessionManager->getSessionMetadata($channel);

            if ($channel->status === 'needs_relogin') {
                $channel->update(['status' => 'active']);
            }

            $this->info("Đã lưu phiên đăng nhập cho kênh: {$channel->channel_name}!");
            if ($synced) {
                $this->info("✔ Đã đồng bộ Session JSON ({$meta['cookie_count']} cookies) vào Database Neon để gắn Production!");
            }

            if ($printState && !empty($channel->session_state)) {
                $this->line('');
                $this->comment('=== PORTABLE SESSION JSON (COPY GẮN VÀO PRODUCTION) ===');
                $this->line($channel->session_state);
                $this->comment('=== END SESSION JSON ===');
            }

            return Command::SUCCESS;
        }

        $this->error("Quá trình đăng nhập bị lỗi hoặc bị hủy: " . $process->getErrorOutput());
        return Command::FAILURE;
    }
}
