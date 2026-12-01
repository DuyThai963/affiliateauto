<?php

namespace App\Drivers\LLM;

use App\Core\Contracts\LlmDriverInterface;
use App\Core\DTOs\ScriptDataDto;

class MockLlmDriver implements LlmDriverInterface
{
    /**
     * Generate mock structured video script.
     *
     * @param array<string, mixed> $options
     */
    public function generateScript(string $prompt, array $options = []): ScriptDataDto
    {
        $productName = $options['product_name'] ?? 'Sản phẩm siêu tiện ích';
        $channelType = $options['channel_type'] ?? 'affiliate';
        $renderDriver = $options['render_driver'] ?? null;
        $contentStream = $options['content_stream'] ?? 'product_sales';
        $seriesTitle = $options['series_title'] ?? null;
        $episodeNumber = isset($options['episode_number']) ? (int) $options['episode_number'] : null;
        $totalEpisodes = isset($options['total_episodes']) ? (int) $options['total_episodes'] : null;

        $isMuse60s = ($renderDriver === 'muse_sheet_bridge')
            || str_contains($prompt, 'MUSEAI')
            || str_contains($prompt, '60 GIÂY')
            || str_contains($prompt, '6 PHÂN CẢNH');

        if ($isMuse60s) {
            $isAffiliate = ($channelType === 'affiliate');
            $episodePrefix = ($seriesTitle && $episodeNumber && $totalEpisodes)
                ? "Tập {$episodeNumber}/{$totalEpisodes}: "
                : '';

            if ($isAffiliate) {
                $title = mb_substr("{$episodePrefix}Giải pháp {$productName} thay đổi cuộc sống", 0, 60);
                $hookText = "Đừng bỏ qua {$productName} nếu bạn đang gặp vấn đề này!";
                $voiceScene6 = "Bấm ngay vào Giỏ Hàng màu vàng góc trái màn hình để săn {$productName} giá ưu đãi hôm nay!";
                $visualScene6 = "Cảnh nhân vật mỉm cười sử dụng {$productName}, mũi tên chỉ về Giỏ Hàng góc trái màn hình.";
                $summary = "{$episodePrefix}Giới thiệu giải pháp {$productName} theo mạch {$contentStream} và điều hướng giỏ hàng.";
                $hashtags = '#affiliate #review #dealhot #muataitiktok';
            } else {
                $topicLabel = $seriesTitle ?: "Chủ đề {$contentStream}";
                $title = mb_substr("{$episodePrefix}{$topicLabel} - Khám phá 60s", 0, 60);
                $hookText = $episodePrefix
                    ? "{$episodePrefix}Diễn biến bất ngờ tiếp theo sẽ khiến bạn kinh ngạc!"
                    : "Dừng lại 3 giây! Bí mật ({$contentStream}) sẽ thay đổi góc nhìn của bạn!";
                $voiceScene6 = ($episodeNumber && $totalEpisodes && $episodeNumber < $totalEpisodes)
                    ? "Chuyện gì sẽ xảy ra ở Tập " . ($episodeNumber + 1) . "? Bấm theo dõi kênh để không bỏ lỡ phần tiếp theo!"
                    : "Đón nhận thông điệp ý nghĩa này và bấm theo dõi kênh để đồng hành ở các series sau.";
                $visualScene6 = "Bình minh rực rỡ chiếu sáng toàn bộ không gian, nhân vật nhìn thẳng ống kính đầy ấn tượng.";
                $summary = "{$episodePrefix}Khai thác chuyên sâu mạch {$contentStream} trong 60 giây giữ chân người xem.";
                $hashtags = '#museai #khampha #xuhuong #kienthuc #series';
            }

            $voice1 = $episodeNumber && $episodeNumber > 1
                ? "Tiếp nối diễn biến tập trước của {$seriesTitle}, câu chuyện bước sang bước ngoặt mới."
                : "Có bao giờ bạn tự hỏi điều kỳ lạ phía sau mạch nội dung {$contentStream} là gì?";

            return new ScriptDataDto(
                title: $title,
                hookText: $hookText,
                voiceScript: "{$voice1} Cảnh 2: Mọi chi tiết ẩn giấu bắt đầu hé lộ từng lớp sự thật. Cảnh 3: Khi bước ngoặt xuất hiện, tất cả mảnh ghép đã khớp lại hoàn hảo. Cảnh 4: Chứng kiến tận mắt sự thay đổi rõ rệt qua từng khung hình sống động. Cảnh 5: Đây chính là điểm bùng nổ giá trị quan trọng nhất của toàn bộ hành trình. Cảnh 6: {$voiceScene6}",
                visualPrompts: [
                    [
                        'start_sec' => 0,
                        'end_sec' => 10,
                        'scene_index' => 1,
                        'visual_query' => 'Góc nhìn điện ảnh siêu thực, giữ nguyên tạo hình nhân vật chính ở khung cảnh mở đầu đầy kịch tính.',
                        'voice_segment' => $voice1,
                    ],
                    [
                        'start_sec' => 10,
                        'end_sec' => 20,
                        'scene_index' => 2,
                        'visual_query' => 'Cận cảnh biểu cảm nhân vật chính quan sát manh mối, ánh sáng tương phản điện ảnh đồng nhất.',
                        'voice_segment' => 'Mọi chi tiết ẩn giấu bắt đầu hé lộ từng lớp sự thật.',
                    ],
                    [
                        'start_sec' => 20,
                        'end_sec' => 30,
                        'scene_index' => 3,
                        'visual_query' => 'Khoảnh khắc bước ngoặt bùng nổ ánh sáng, nhân vật tìm ra chìa khóa cốt lõi.',
                        'voice_segment' => 'Khi bước ngoặt xuất hiện, tất cả mảnh ghép đã khớp lại hoàn hảo.',
                    ],
                    [
                        'start_sec' => 30,
                        'end_sec' => 40,
                        'scene_index' => 4,
                        'visual_query' => $isAffiliate
                            ? "Cận cảnh trải nghiệm thực tế sản phẩm {$productName} trong cùng bối cảnh điện ảnh."
                            : 'Toàn cảnh chuyển động mượt mà thể hiện sự biến chuyển trực quan rõ rệt.',
                        'voice_segment' => 'Chứng kiến tận mắt sự thay đổi rõ rệt qua từng khung hình sống động.',
                    ],
                    [
                        'start_sec' => 40,
                        'end_sec' => 50,
                        'scene_index' => 5,
                        'visual_query' => 'Nhân vật đứng giữa không gian rộng lớn với ánh sáng vàng kim lan tỏa, góc quay slow-motion.',
                        'voice_segment' => 'Đây chính là điểm bùng nổ giá trị quan trọng nhất của toàn bộ hành trình.',
                    ],
                    [
                        'start_sec' => 50,
                        'end_sec' => 60,
                        'scene_index' => 6,
                        'visual_query' => $visualScene6,
                        'voice_segment' => $voiceScene6,
                    ],
                ],
                caption: "{$title}. Bạn nghĩ sao về diễn biến này? {$hashtags}",
                hashtags: $hashtags,
                videoSummary: $summary
            );
        }

        if ($channelType === 'growth') {
            $epPrefix = ($seriesTitle && $episodeNumber && $totalEpisodes) ? "Tập {$episodeNumber}/{$totalEpisodes}: " : '';

            return new ScriptDataDto(
                title: mb_substr("{$epPrefix}Bí mật ({$contentStream}) khiến 99% người xem bất ngờ!", 0, 60),
                hookText: 'Dừng lại 3 giây! Bạn có đang bỏ lỡ sự thật cực hay này không?',
                voiceScript: "{$epPrefix}Nếu bạn muốn khám phá trọn vẹn chủ đề {$contentStream}, hãy xem hết video này. Từng chi tiết nhỏ đều ẩn chứa góc nhìn thú vị giúp bạn hiểu sâu sắc hơn mỗi ngày. Theo dõi kênh để đón xem tiếp nhé!",
                visualPrompts: [
                    '00:00 - Cảnh cận mặt ngạc nhiên, text giật tít nổi bật',
                    '00:05 - Bối cảnh dẫn chuyện bám sát chủ đề kênh',
                    '00:15 - Phân cảnh minh họa bước ngoặt bất ngờ',
                    '00:25 - Lời kêu gọi tương tác và bấm theo dõi kênh',
                ],
                caption: "{$epPrefix}Khám phá chủ đề {$contentStream}! Bạn thấy sao? 👇 #meohay #kienthuc #xuhuong #viral",
                hashtags: '#meohay #kienthuc #xuhuong #viral',
                videoSummary: "{$epPrefix}Video kéo view chủ đề {$contentStream}."
            );
        }

        return new ScriptDataDto(
            title: 'Trải nghiệm thực tế ' . $productName . ' - Có đáng tiền như đồn thổi?',
            hookText: 'Đừng dại mua ' . $productName . ' nếu bạn chưa biết sự thật chấn động này!',
            voiceScript: 'Mình đã dùng thử ' . $productName . ' liên tục trong 1 tuần qua và đây là kết quả chân thực nhất. Thiết kế nhỏ gọn, hiệu năng vượt trội và quan trọng nhất là giá đang cực ưu đãi. Link sản phẩm chính hãng mình đã ghim ngay góc trái giỏ hàng, bấm vào kẻo hết mã giảm giá nhé!',
            visualPrompts: [
                '00:00 - Cầm sản phẩm đập vào khung hình, hiệu ứng âm thanh giật mình',
                '00:03 - So sánh thực tế trước và sau khi sử dụng thiết bị',
                '00:08 - Cận cảnh chi tiết tính năng độc đáo và nút bấm',
                '00:12 - Bàn tay chỉ thẳng vào nút Giỏ Hàng góc trái màn hình',
            ],
            caption: 'Đánh giá chân thực ' . $productName . '. Giá rẻ bất ngờ, săn sale ngay góc trái giỏ hàng nhé cả nhà! 🛒🔥 #review #affiliate #dealhot #muataitiktok',
            hashtags: '#review #affiliate #dealhot #muataitiktok',
            videoSummary: 'Đánh giá trải nghiệm thực tế sản phẩm ' . $productName . ' và điều hướng mua hàng giỏ hàng góc trái.'
        );
    }
}
