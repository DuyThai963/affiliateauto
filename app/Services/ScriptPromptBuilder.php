<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Product;
use App\Models\VideoSeries;
use App\Models\VideoTask;

class ScriptPromptBuilder
{
    /**
     * Xây dựng Prompt hoàn chỉnh trực tiếp từ VideoTask (tự nạp ngữ cảnh Series & các tập trước nếu có).
     */
    public function buildPromptForTask(VideoTask $videoTask, ?string $customTopic = null): string
    {
        $channel = $videoTask->channel;
        if ($channel === null) {
            return $this->buildGrowthPrompt($customTopic);
        }

        $series = $videoTask->series;
        $episodeNumber = $videoTask->episode_number;
        $previousSummaries = [];

        if ($series !== null && $episodeNumber !== null && $episodeNumber > 1) {
            $previousTasks = VideoTask::query()
                ->where('series_id', $series->id)
                ->where('episode_number', '<', $episodeNumber)
                ->orderBy('episode_number')
                ->get(['episode_number', 'title', 'video_summary']);

            foreach ($previousTasks as $previousTask) {
                $summaryText = $previousTask->video_summary ?: $previousTask->title ?: 'Đã hoàn thành diễn biến trước đó.';
                $previousSummaries[] = "Tập {$previousTask->episode_number}: {$summaryText}";
            }
        }

        return $this->buildPrompt(
            channel: $channel,
            product: $videoTask->product,
            customTopic: $customTopic,
            series: $series,
            episodeNumber: $episodeNumber,
            previousEpisodeSummaries: $previousSummaries
        );
    }

    /**
     * Xây dựng Prompt hoàn chỉnh dựa trên kênh, sản phẩm và ngữ cảnh Series (nếu có).
     *
     * @param array<int, string> $previousEpisodeSummaries
     */
    public function buildPrompt(
        Channel $channel,
        ?Product $product = null,
        ?string $customTopic = null,
        ?VideoSeries $series = null,
        ?int $episodeNumber = null,
        array $previousEpisodeSummaries = []
    ): string {
        if ($channel->render_driver === 'muse_sheet_bridge') {
            return $this->buildMuse60sPrompt(
                channel: $channel,
                product: $product,
                customTopic: $customTopic,
                series: $series,
                episodeNumber: $episodeNumber,
                previousEpisodeSummaries: $previousEpisodeSummaries
            );
        }

        if ($channel->type === 'growth') {
            return $this->buildGrowthPrompt(
                topic: $customTopic,
                channel: $channel,
                series: $series,
                episodeNumber: $episodeNumber,
                previousEpisodeSummaries: $previousEpisodeSummaries
            );
        }

        return $this->buildAffiliatePrompt(
            product: $product,
            customAngle: $customTopic,
            channel: $channel,
            series: $series,
            episodeNumber: $episodeNumber,
            previousEpisodeSummaries: $previousEpisodeSummaries
        );
    }

    /**
     * Prompt chuyên biệt cho MuseAI (60 giây, đúng 6 phân cảnh x 10s, hỗ trợ Series nhiều tập & chuyển hướng Growth/Affiliate).
     *
     * @param array<int, string> $previousEpisodeSummaries
     */
    public function buildMuse60sPrompt(
        Channel $channel,
        ?Product $product = null,
        ?string $customTopic = null,
        ?VideoSeries $series = null,
        ?int $episodeNumber = null,
        array $previousEpisodeSummaries = []
    ): string {
        $contentStream = $channel->content_stream ?: 'product_sales';
        $streamDescription = $this->getStreamDescription($contentStream);
        $customDirective = !empty($channel->custom_prompt_directive)
            ? "CHỈ THỊ PROMPT KHÓA CỨNG CỦA KÊNH:\n{$channel->custom_prompt_directive}\n(BẮT BUỘC TUÂN THỦ TUYỆT ĐỐI MẠCH NỘI DUNG VÀ PHONG CÁCH NÀY)"
            : "KHÔNG CÓ CHỈ THỊ RIÊNG, TUÂN THỦ MẠCH NỘI DUNG CHÍNH.";

        $topic = $customTopic;
        if (empty($topic)) {
            if ($series !== null) {
                $epLabel = $episodeNumber ?: 1;
                $topic = "Series \"{$series->title}\" - Tập {$epLabel}/{$series->total_episodes}: {$series->story_premise}";
            } elseif ($channel->type === 'affiliate' && $product !== null) {
                $topic = "Đánh giá và giải pháp đột phá từ sản phẩm: {$product->product_name}";
            } else {
                $topic = $this->getDefaultTopicForStream($contentStream);
            }
        }

        $channelDirectionBlock = $this->buildChannelDirectionBlock($channel, $product);
        $seriesBlock = $this->buildSeriesContextBlock($series, $episodeNumber, $previousEpisodeSummaries);
        $formatSpec = $channel->resolveVideoFormatSpec();

        return <<<PROMPT
BẠN LÀ CHUYÊN GIA BIÊN KỊCH VIDEO DÀI 60 GIÂY CHO HỆ THỐNG SINH VIDEO MUSEAI ĐỈNH CAO.
NHIỆM VỤ: Sáng tác kịch bản 60 giây gồm ĐÚNG 6 PHÂN CẢNH LIÊN TIẾP (MỖI CẢNH 10 GIÂY), có lời thoại tiếng Việt liền mạch và chỉ dẫn hình ảnh (visual_prompts) đồng nhất về phong cách, ánh sáng và nhân vật.

ĐỊNH DẠNG VIDEO BẮT BUỘC: {$formatSpec['label']} (Khung hình {$formatSpec['ratio']}, bố cục chuẩn {$formatSpec['orientation']}).
CHỦ ĐỀ CHÍNH: {$topic}
MẠCH NỘI DUNG KHÓA CỦA KÊNH: {$contentStream} ({$streamDescription})
{$customDirective}
{$channelDirectionBlock}
{$seriesBlock}

QUY TẮC CẤU TRÚC 60 GIÂY (6 PHÂN CẢNH x 10 GIÂY):
- Cảnh 1 (0 - 10s): Hook & Đặt vấn đề chấn động. Kích thích sự tò mò hoặc đánh trúng điểm đau sâu sắc.
- Cảnh 2 (10 - 20s): Mở rộng tình huống, đào sâu chi tiết, đưa ra sự thật ít người biết hoặc nghịch lý.
- Cảnh 3 (20 - 30s): Điểm bùng nổ / Bước ngoặt, bắt đầu hé lộ giải pháp hoặc góc nhìn đột phá.
- Cảnh 4 (30 - 40s): Phân tích chuyên sâu / Chứng minh thực tế / Trải nghiệm trực quan sống động.
- Cảnh 5 (40 - 50s): Cao trào giá trị / Bài học then chốt hoặc kiểm chứng hiệu quả vượt trội.
- Cảnh 6 (50 - 60s): Đúc kết thông điệp sâu sắc, kêu gọi hành động (CTA) kết thúc ấn tượng (hoặc gợi mở tập tiếp theo nếu đang làm Series).

ĐỘ DÀI LỜI THOẠI: Toàn bộ voice_script dài khoảng 130 - 160 từ tiếng Việt (tốc độ đọc vừa phải, giàu cảm xúc, đủ 60 giây).
TÍNH ĐỒNG NHẤT HÌNH ẢNH: Tất cả visual_query trong 6 cảnh phải giữ cùng tông màu, phong cách điện ảnh (cinematic style), mô tả camera rõ ràng để AI sinh video không bị nhảy nhân vật hoặc lệch phong cách.

ĐỊNH DẠNG ĐẦU RA BẮT BUỘC:
Bạn PHẢI trả về duy nhất 1 chuỗi JSON hợp lệ (không kèm giải thích, không bọc markdown ```json) theo cấu trúc:
{
  "title": "Tiêu đề video cuốn hút dưới 60 ký tự",
  "hook_text": "Câu text giật tít hiển thị trên màn hình ở cảnh 1",
  "video_summary": "Tóm tắt ngắn 1-2 câu về diễn biến chính và kết thúc của video/tập này để lưu mạch truyện",
  "voice_script": "Toàn bộ kịch bản lời thoại liền mạch 60 giây, kết nối trọn vẹn từ cảnh 1 đến cảnh 6",
  "visual_prompts": [
    {
      "start_sec": 0,
      "end_sec": 10,
      "scene_index": 1,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 1 (0-10s) cho MuseAI, chỉ rõ nhân vật, bối cảnh, ánh sáng, góc máy",
      "voice_segment": "Đoạn lời thoại đọc trong 10 giây đầu"
    },
    {
      "start_sec": 10,
      "end_sec": 20,
      "scene_index": 2,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 2 (10-20s), giữ nguyên nhân vật và phong cách",
      "voice_segment": "Đoạn lời thoại đọc trong 10-20s"
    },
    {
      "start_sec": 20,
      "end_sec": 30,
      "scene_index": 3,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 3 (20-30s), giữ nguyên nhân vật và phong cách",
      "voice_segment": "Đoạn lời thoại đọc trong 20-30s"
    },
    {
      "start_sec": 30,
      "end_sec": 40,
      "scene_index": 4,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 4 (30-40s), giữ nguyên nhân vật và phong cách",
      "voice_segment": "Đoạn lời thoại đọc trong 30-40s"
    },
    {
      "start_sec": 40,
      "end_sec": 50,
      "scene_index": 5,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 5 (40-50s), giữ nguyên nhân vật và phong cách",
      "voice_segment": "Đoạn lời thoại đọc trong 40-50s"
    },
    {
      "start_sec": 50,
      "end_sec": 60,
      "scene_index": 6,
      "visual_query": "Mô tả chi tiết hình ảnh cảnh 6 (50-60s), cảnh kết thúc ấn tượng",
      "voice_segment": "Đoạn lời thoại đọc trong 50-60s"
    }
  ],
  "caption": "Mô tả video trên mạng xã hội kèm câu hỏi kích thích bình luận",
  "hashtags": "#museai #khampha #xuhuong #kienthuc #viral"
}
PROMPT;
    }

    /**
     * Prompt dành riêng cho Kênh Growth (Xây kênh viral, kích thích tương tác, KHÔNG bán hàng).
     *
     * @param array<int, string> $previousEpisodeSummaries
     */
    public function buildGrowthPrompt(
        ?string $topic = null,
        ?Channel $channel = null,
        ?VideoSeries $series = null,
        ?int $episodeNumber = null,
        array $previousEpisodeSummaries = []
    ): string {
        $chosenTopic = $topic;
        $contentStreamDirective = '';

        if ($channel !== null) {
            $stream = $channel->content_stream ?: 'science';
            if (empty($chosenTopic)) {
                $chosenTopic = $series !== null
                    ? "Series \"{$series->title}\" - Tập " . ($episodeNumber ?: 1) . "/{$series->total_episodes}"
                    : $this->getDefaultTopicForStream($stream);
            }
            $streamDescription = $this->getStreamDescription($stream);
            $contentStreamDirective .= "\nMẠCH NỘI DUNG CỐ ĐỊNH: {$stream} ({$streamDescription})\n";
            if (!empty($channel->custom_prompt_directive)) {
                $contentStreamDirective .= "CHỈ THỊ RIÊNG KHÓA CỨNG: {$channel->custom_prompt_directive}\n";
            }
        }

        if (empty($chosenTopic)) {
            $chosenTopic = 'Một sự thật khoa học gây sốc hoặc bí mật tâm lý đời thường ít ai biết';
        }

        $seriesBlock = $this->buildSeriesContextBlock($series, $episodeNumber, $previousEpisodeSummaries);

        return <<<PROMPT
BẠN LÀ CHUYÊN GIA BIÊN KỊCH VIDEO NGẮN VIRAL (TIKTOK / REELS / YOUTUBE SHORTS) ĐỈNH CAO.
NHIỆM VỤ: Viết một kịch bản video ngắn cực kỳ hấp dẫn, giữ chân người xem từ giây đầu tiên đến giây cuối cùng.

CHỦ ĐỀ: {$chosenTopic}
{$contentStreamDirective}
{$seriesBlock}

QUY TẮC BẮT BUỘC (STRICT GUIDELINES):
1. ĐỘ DÀI: Lời thoại (voice_script) khoảng 80 - 120 từ tiếng Việt (thời lượng đọc tự nhiên khoảng 25 - 40 giây).
2. 3 GIÂY ĐẦU (HOOK): Phải giật tít, nêu vấn đề nghịch lý, gây tranh cãi hoặc kích thích sự tò mò tột độ.
3. PHONG CÁCH: Nhịp độ nhanh, dồn dập, giọng điệu tự nhiên, từ ngữ đời thường, giàu cảm xúc.
4. TUYỆT ĐỐI CẤM (STRICTLY PROHIBITED):
   - KHÔNG nhắc đến bất kỳ sản phẩm, thương hiệu cụ thể nào.
   - KHÔNG dùng các từ khóa bán hàng: "mua", "giảm giá", "sale", "giỏ hàng", "shop", "link", "ưu đãi".
   - Đây là kênh Growth để kéo tương tác và giữ chân khán giả, KHÔNG PHẢI KÊNH BÁN HÀNG.
5. HASHTAGS: Tập trung vào độ phủ rộng như #fyp #viral #kienthuc #xuhuong #khampha.

ĐỊNH DẠNG ĐẦU RA BẮT BUỘC:
Bạn PHẢI trả về duy nhất 1 chuỗi JSON hợp lệ (không kèm giải thích, không markdown code block ```json) theo cấu trúc:
{
  "title": "Tiêu đề video ngắn gọn dưới 60 ký tự",
  "hook_text": "Dòng chữ giật tít xuất hiện trên màn hình trong 3 giây đầu",
  "video_summary": "Tóm tắt ngắn nội dung video",
  "voice_script": "Toàn bộ kịch bản lời thoại liền mạch, ngắt nghỉ rõ ràng để chuyển sang giọng đọc AI",
  "visual_prompts": [
    {
      "start_sec": 0,
      "end_sec": 3,
      "visual_query": "Gợi ý hình ảnh/footage mở đầu gây sốc"
    },
    {
      "start_sec": 3,
      "end_sec": 15,
      "visual_query": "Gợi ý phân cảnh minh họa nội dung chính"
    },
    {
      "start_sec": 15,
      "end_sec": 35,
      "visual_query": "Gợi ý phân cảnh kết luận bất ngờ"
    }
  ],
  "caption": "Mô tả ngắn gọn, hấp dẫn kèm câu hỏi gợi mở thảo luận ở phần bình luận",
  "hashtags": "#fyp #viral #kienthuc #xuhuong"
}
PROMPT;
    }

    /**
     * Prompt dành riêng cho Kênh Affiliate (Mô hình AIDA thực chiến, giải quyết nỗi đau & điều hướng giỏ hàng).
     *
     * @param array<int, string> $previousEpisodeSummaries
     */
    public function buildAffiliatePrompt(
        ?Product $product = null,
        ?string $customAngle = null,
        ?Channel $channel = null,
        ?VideoSeries $series = null,
        ?int $episodeNumber = null,
        array $previousEpisodeSummaries = []
    ): string {
        $productName = $product?->product_name ?: 'Sản phẩm gia dụng thông minh tiện ích';
        $productNotes = $product?->notes ?: 'Thiết kế nhỏ gọn, bền bỉ, tiết kiệm 70% thời gian thao tác, giá cực hời';
        $angle = $customAngle ?: 'Giải quyết sai lầm phổ biến hàng ngày';
        $contentStreamDirective = '';

        if ($channel !== null) {
            $stream = $channel->content_stream ?: 'product_sales';
            $streamDescription = $this->getStreamDescription($stream);
            $contentStreamDirective .= "\nMẠCH NỘI DUNG CỐ ĐỊNH: {$stream} ({$streamDescription})\n";
            if (!empty($channel->custom_prompt_directive)) {
                $contentStreamDirective .= "CHỈ THỊ RIÊNG KHÓA CỨNG: {$channel->custom_prompt_directive}\n";
            }
        }

        $seriesBlock = $this->buildSeriesContextBlock($series, $episodeNumber, $previousEpisodeSummaries);

        return <<<PROMPT
BẠN LÀ BẬC THẦY SÁNG TẠO NỘI DUNG TIKTOK SHOP & SHOPEE VIDEO CHUYỂN ĐỔI CAO (AIDA MODEL).
NHIỆM VỤ: Viết một kịch bản video review ngắn đánh trúng tâm lý, tạo cảm xúc muốn sở hữu ngay sản phẩm.

THÔNG TIN SẢN PHẨM:
- Tên sản phẩm: {$productName}
- Điểm nổi bật & tính năng cốt lõi: {$productNotes}
- Góc tiếp cận (Angle): {$angle}
{$contentStreamDirective}
{$seriesBlock}

CẤU TRÚC KỊCH BẢN BẮT BUỘC (MÔ HÌNH AIDA THỰC CHIẾN):
1. GIÂY 0 - 3 (ATTENTION / HOOK):
   - Đánh thẳng vào nỗi đau nhức nhối hoặc thói quen sai lầm tai hại mà đa số mọi người đang mắc phải.
2. GIÂY 3 - 15 (INTEREST & PROBLEM):
   - Mô tả cảm giác ức chế, phiền toái, tốn thời gian/tiền bạc khi chưa có sản phẩm giải quyết.
3. GIÂY 15 - 30 (DESIRE & SOLUTION):
   - Xuất hiện giải pháp: Giới thiệu {$productName}.
   - Nêu bật ngay 1-2 tính năng đắt giá nhất ({$productNotes}) và chứng minh hiệu quả thực tế.
4. 3 GIÂY CUỐI (ACTION / CTA):
   - Kêu gọi hành động trực tiếp và điều hướng mắt/tay người xem: Hướng dẫn bấm vào biểu tượng Giỏ Hàng màu vàng ở góc trái phía dưới màn hình để săn giá sale hời hôm nay.
5. HASHTAGS: #goclamdep #tieudungthongminh #affiliatemarketing #reviewgiaoduc #dealhot #muataitiktok

ĐỊNH DẠNG ĐẦU RA BẮT BUỘC:
Bạn PHẢI trả về duy nhất 1 chuỗi JSON hợp lệ (không kèm giải thích, không markdown code block ```json) theo cấu trúc:
{
  "title": "Tiêu đề video đánh giá ngắn dưới 60 ký tự",
  "hook_text": "Câu chữ giật tít hiển thị 3 giây đầu",
  "video_summary": "Tóm tắt ngắn nội dung video đánh giá",
  "voice_script": "Toàn bộ lời thoại liền mạch từ Hook -> Nỗi đau -> Giải pháp -> Kêu gọi bấm góc trái giỏ hàng",
  "visual_prompts": [
    {
      "start_sec": 0,
      "end_sec": 3,
      "visual_query": "Cảnh quay nỗi đau hoặc sai lầm thường gặp của khách hàng"
    },
    {
      "start_sec": 3,
      "end_sec": 15,
      "visual_query": "Cảnh khó chịu, bất tiện trong sinh hoạt"
    },
    {
      "start_sec": 15,
      "end_sec": 28,
      "visual_query": "Cận cảnh mở hộp và sử dụng sản phẩm {$productName}"
    },
    {
      "start_sec": 28,
      "end_sec": 32,
      "visual_query": "Mũi tên hoặc ngón tay chỉ về góc trái màn hình nơi có nút giỏ hàng"
    }
  ],
  "caption": "Mô tả sản phẩm ngắn gọn, giục săn ưu đãi kèm hashtag",
  "hashtags": "#goclamdep #tieudungthongminh #affiliatemarketing #reviewgiaoduc #dealhot"
}
PROMPT;
    }

    /**
     * Xây dựng khối chỉ dẫn chuyển hướng Growth vs Affiliate rõ ràng cho prompt 60s.
     */
    protected function buildChannelDirectionBlock(Channel $channel, ?Product $product = null): string
    {
        if ($channel->type === 'affiliate') {
            $productName = $product?->product_name ?: 'Sản phẩm chủ lực trong giỏ hàng kênh';
            $productNotes = $product?->notes ?: 'Chất lượng vượt trội, giải quyết trực tiếp vấn đề thực tế';

            return <<<DIRECTION
CHẾ ĐỘ KÊNH HIỆN TẠI: AFFILIATE (BÁN HÀNG / CHUYỂN ĐỔI ĐƠN HÀNG)
- Lồng ghép tự nhiên sản phẩm "{$productName}" ({$productNotes}) vào mạch câu chuyện ở Cảnh 3-5 như giải pháp mấu chốt.
- Cảnh 6 BẮT BUỘC có lời kêu gọi bấm vào biểu tượng Giỏ Hàng màu vàng góc trái màn hình để chốt đơn ưu đãi.
DIRECTION;
        }

        return <<<DIRECTION
CHẾ ĐỘ KÊNH HIỆN TẠI: GROWTH (XÂY KÊNH KÉO VIEW / GIỮ CHÂN KHÁN GIẢ)
- TUYỆT ĐỐI KHÔNG nhắc tên sản phẩm thương mại, không bán hàng, không nhắc từ khóa "mua ngay", "giỏ hàng", "link", "giảm giá".
- Tập trung hoàn toàn vào câu chuyện cuốn hút, giá trị cảm xúc/kiến thức và kêu gọi theo dõi kênh để xem tiếp.
DIRECTION;
    }

    /**
     * Xây dựng khối ngữ cảnh Series & mạch nối tiếp các tập trước.
     *
     * @param array<int, string> $previousEpisodeSummaries
     */
    protected function buildSeriesContextBlock(?VideoSeries $series, ?int $episodeNumber, array $previousEpisodeSummaries): string
    {
        if ($series === null) {
            return '';
        }

        $currentEpisode = $episodeNumber ?: 1;
        $totalEpisodes = max(1, $series->total_episodes);
        $characterBible = !empty($series->character_bible)
            ? $series->character_bible
            : 'Giữ nguyên ngoại hình, trang phục nhân vật chính và bối cảnh chủ đạo xuyên suốt các tập.';

        $previousBlock = !empty($previousEpisodeSummaries)
            ? "DIỄN BIẾN CÁC TẬP TRƯỚC (BẮT BUỘC NỐI TIẾP MẠCH TRUYỆN):\n- " . implode("\n- ", $previousEpisodeSummaries)
            : "ĐÂY LÀ TẬP MỞ ĐẦU (Tập 1): Thiết lập bối cảnh, giới thiệu nhân vật và xung đột chính.";

        $pacingDirective = match (true) {
            $currentEpisode === 1 => 'Nhiệm vụ Tập 1: Mở đầu lôi cuốn, giới thiệu nhân vật và kết thúc bằng tình huống gợi tò mò để khán giả bấm xem Tập 2.',
            $currentEpisode < $totalEpisodes => "Nhiệm vụ Tập {$currentEpisode}/{$totalEpisodes}: Nối tiếp trực tiếp từ đoạn kết tập trước (không kể lại dài dòng), đẩy cao trào mới và kết thúc ở điểm mở dẫn sang Tập " . ($currentEpisode + 1) . '.',
            default => "Nhiệm vụ Tập Cuối ({$currentEpisode}/{$totalEpisodes}): Giải quyết trọn vẹn nút thắt của cả bộ Series, tạo cái kết đọng lại cảm xúc mạnh mẽ.",
        };

        return <<<SERIES_BLOCK
NGỮ CẢNH SERIES PHIM AI NHIỀU TẬP:
- Tên Series: {$series->title}
- Tập hiện tại: Tập {$currentEpisode} / {$totalEpisodes} (Thời lượng mục tiêu: {$series->episode_duration_seconds} giây)
- Cốt truyện tổng thể: {$series->story_premise}
- Character & Visual Bible (KHÓA CỨNG NHÂN VẬT): {$characterBible}
{$previousBlock}
- {$pacingDirective}
- TIÊU ĐỀ BẮT BUỘC bắt đầu bằng: "Tập {$currentEpisode}/{$totalEpisodes}: ..."
SERIES_BLOCK;
    }

    /**
     * Mô tả chi tiết cho từng mạch nội dung (content stream).
     */
    public function getStreamDescription(string $contentStream): string
    {
        return match ($contentStream) {
            'science' => 'Khoa học, hiện tượng tự nhiên kỳ thú, giải thích nguyên lý đời sống',
            'medical_health' => 'Y khoa, sức khỏe, thói quen sinh hoạt và chăm sóc cơ thể',
            'universe' => 'Vũ trụ học, thiên văn, các vì sao và bí ẩn không gian',
            'spirituality' => 'Tâm linh, triết lý nhân sinh, chữa lành và luật nhân quả',
            'custom' => 'Định hướng nội dung độc bản theo chỉ thị riêng',
            default => 'Bán hàng, giới thiệu sản phẩm và đánh giá chuyển đổi đơn hàng',
        };
    }

    /**
     * Chủ đề mặc định tương ứng với từng mạch nội dung.
     */
    public function getDefaultTopicForStream(string $contentStream): string
    {
        return match ($contentStream) {
            'science' => 'Hiện tượng vật lý kỳ lạ xảy ra ngay trong căn bếp nhà bạn',
            'medical_health' => 'Dấu hiệu tiềm ẩn trên móng tay cảnh báo sức khỏe nội tạng',
            'universe' => 'Điều gì sẽ xảy ra nếu một hố đen siêu nhỏ bay ngang qua Trái Đất?',
            'spirituality' => 'Quy luật buông bỏ và năng lượng bình an trong tâm thức',
            'custom' => 'Câu chuyện độc đáo mang thông điệp sâu sắc',
            default => 'Giải pháp tiện ích giải phóng sức lao động mỗi ngày',
        };
    }
}
