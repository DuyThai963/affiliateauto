<?php

namespace App\Console\Commands;

use App\Services\GoogleSheetBridgeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncGoogleSheetMuseCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:sync-google-sheet-muse';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Đồng bộ các video MuseAI đã hoàn thành từ Google Sheet về kho đệm và kho Cloud 5TB';

    /**
     * Execute the console command.
     */
    public function handle(GoogleSheetBridgeService $sheetBridgeService): int
    {
        $this->info("Bắt đầu quét Google Sheet tìm video MuseAI đã hoàn thành (status = 'MUSE_DONE')...");
        Log::info("SyncGoogleSheetMuseCommand: Bắt đầu quét Google Sheet.");

        $syncedCount = $sheetBridgeService->syncCompletedTasksFromSheet();

        if ($syncedCount > 0) {
            $this->info("✔ Đã đồng bộ thành công {$syncedCount} video từ MuseAI về kho đệm và kho 5TB!");
            Log::info("SyncGoogleSheetMuseCommand: Đã đồng bộ {$syncedCount} video từ Google Sheet.");
        } else {
            $this->comment("Không có video mới nào cần đồng bộ từ Google Sheet.");
        }

        return Command::SUCCESS;
    }
}
