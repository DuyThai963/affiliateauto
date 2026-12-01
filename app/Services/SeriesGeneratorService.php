<?php

namespace App\Services;

use App\Core\Contracts\LlmDriverInterface;
use App\Models\Channel;
use App\Models\Product;
use App\Models\VideoSeries;
use App\Models\VideoTask;
use Illuminate\Support\Facades\Log;

class SeriesGeneratorService
{
    public function __construct(
        protected ScriptPromptBuilder $promptBuilder,
        protected LlmDriverInterface $llmDriver,
        protected GoogleSheetBridgeService $sheetBridgeService
    ) {
    }

    /**
     * Tạo một bộ Series nhiều tập (VD: 5 tập x 60 giây) và sinh kịch bản nối tiếp từng tập từ Tập 1 -> Tập N.
     *
     * @return array{series: VideoSeries, tasks: array<int, VideoTask>}
     */
    public function createSeriesAndGenerateEpisodes(
        Channel $channel,
        string $title,
        string $storyPremise,
        ?string $characterBible = null,
        int $totalEpisodes = 5,
        int $episodeDurationSeconds = 60,
        ?Product $product = null
    ): array {
        $totalEpisodes = max(1, min(20, $totalEpisodes));
        $episodeDurationSeconds = max(15, min(180, $episodeDurationSeconds));

        $series = VideoSeries::query()->create([
            'channel_id' => $channel->id,
            'title' => $title,
            'total_episodes' => $totalEpisodes,
            'episode_duration_seconds' => $episodeDurationSeconds,
            'story_premise' => $storyPremise,
            'character_bible' => $characterBible,
            'status' => 'active',
        ]);

        // Nếu là kênh affiliate và chưa truyền sản phẩm, lấy sản phẩm đang active
        if ($channel->type === 'affiliate' && $product === null) {
            $product = Product::query()->where('is_active', true)->inRandomOrder()->first();
        } elseif ($channel->type === 'growth') {
            $product = null;
        }

        $createdTasks = [];
        $previousSummaries = [];

        for ($episodeNumber = 1; $episodeNumber <= $totalEpisodes; $episodeNumber++) {
            $videoTask = VideoTask::query()->create([
                'channel_id' => $channel->id,
                'product_id' => $product?->id,
                'series_id' => $series->id,
                'episode_number' => $episodeNumber,
                'task_type' => $channel->type === 'growth' ? 'growth_reup_clone' : 'affiliate_original',
                'status' => 'scripting',
                'current_step' => "Đang sinh kịch bản Tập {$episodeNumber}/{$totalEpisodes}...",
                'progress' => 10,
            ]);

            $prompt = $this->promptBuilder->buildPrompt(
                channel: $channel,
                product: $product,
                series: $series,
                episodeNumber: $episodeNumber,
                previousEpisodeSummaries: $previousSummaries
            );

            $scriptDataDto = $this->llmDriver->generateScript($prompt, [
                'channel_type' => $channel->type,
                'content_stream' => $channel->content_stream ?: 'product_sales',
                'product_name' => $product?->product_name,
                'render_driver' => $channel->render_driver ?: 'ffmpeg',
                'series_title' => $series->title,
                'episode_number' => $episodeNumber,
                'total_episodes' => $totalEpisodes,
                'character_bible' => $characterBible,
            ]);

            $episodeSummary = $scriptDataDto->videoSummary ?: ($scriptDataDto->hookText ?: $scriptDataDto->title);
            $previousSummaries[] = "Tập {$episodeNumber}: {$episodeSummary}";

            $videoTask->update([
                'title' => $scriptDataDto->title,
                'caption' => $scriptDataDto->caption,
                'hashtags' => $scriptDataDto->hashtags,
                'script_data' => $scriptDataDto->toArray(),
                'video_summary' => $episodeSummary,
                'status' => 'assets_ready',
                'current_step' => "Hoàn tất kịch bản Tập {$episodeNumber}/{$totalEpisodes}",
                'progress' => 25,
            ]);

            if ($channel->render_driver === 'muse_sheet_bridge') {
                $pushed = $this->sheetBridgeService->pushTaskToSheet($videoTask);
                if ($pushed) {
                    $videoTask->update([
                        'current_step' => "Tập {$episodeNumber}/{$totalEpisodes}: Đã đẩy lên Google Sheet Queue (READY_FOR_MUSE)",
                        'progress' => 30,
                    ]);
                }
            }

            $createdTasks[] = $videoTask->fresh();
            Log::info("SeriesGeneratorService: Đã tạo Tập {$episodeNumber}/{$totalEpisodes} cho Series #{$series->id} (Task #{$videoTask->id})");
        }

        return [
            'series' => $series,
            'tasks' => $createdTasks,
        ];
    }

    /**
     * Sinh thử kịch bản mẫu (không lưu DB) để kiểm tra ngay hướng nội dung khi đổi Type / Prompt kênh.
     *
     * @return array{prompt: string, script: array<string, mixed>}
     */
    public function generateSampleScriptPreview(Channel $channel, ?Product $product = null, ?string $customTopic = null): array
    {
        if ($channel->type === 'affiliate' && $product === null) {
            $product = Product::query()->where('is_active', true)->first();
        } elseif ($channel->type === 'growth') {
            $product = null;
        }

        $prompt = $this->promptBuilder->buildPrompt($channel, $product, $customTopic);

        $scriptDataDto = $this->llmDriver->generateScript($prompt, [
            'channel_type' => $channel->type,
            'content_stream' => $channel->content_stream ?: 'product_sales',
            'product_name' => $product?->product_name,
            'render_driver' => $channel->render_driver ?: 'ffmpeg',
        ]);

        return [
            'prompt' => $prompt,
            'script' => $scriptDataDto->toArray(),
        ];
    }
}
