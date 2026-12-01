<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    use HasFactory;

    protected $fillable = [
        'platform',
        'channel_name',
        'type',
        'content_stream',
        'custom_prompt_directive',
        'render_driver',
        'video_format',
        'browser_profile_path',
        'session_state',
        'session_updated_at',
        'daily_post_limit',
        'min_interval_minutes',
        'operation_mode',
        'status',
        'last_posted_at',
        'last_healthchecked_at',
        'health_notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'daily_post_limit' => 'integer',
            'min_interval_minutes' => 'integer',
            'session_updated_at' => 'datetime',
            'last_posted_at' => 'datetime',
            'last_healthchecked_at' => 'datetime',
        ];
    }

    /**
     * Get all video tasks for the channel.
     */
    public function videoTasks(): HasMany
    {
        return $this->hasMany(VideoTask::class, 'channel_id');
    }

    /**
     * Get all AI film series for the channel.
     */
    public function videoSeries(): HasMany
    {
        return $this->hasMany(VideoSeries::class, 'channel_id');
    }

    /**
     * Xác định chuẩn định dạng video (khung hình & độ phân giải) theo kênh hoặc nền tảng.
     * TikTok / Shopee mặc định 9:16 (1080x1920); YouTube mặc định 16:9 (1920x1080).
     *
     * @return array{ratio: string, resolution: string, width: int, height: int, orientation: string, label: string}
     */
    public function resolveVideoFormatSpec(): array
    {
        $configuredFormat = $this->getAttribute('video_format');
        $platform = strtolower((string) $this->platform);

        if ($configuredFormat === '16:9' || ($configuredFormat === null && $platform === 'youtube')) {
            return [
                'ratio' => '16:9',
                'resolution' => '1920x1080',
                'width' => 1920,
                'height' => 1080,
                'orientation' => 'Ngang (Landscape)',
                'label' => '16:9 (Ngang 1920x1080 - YouTube)',
            ];
        }

        return [
            'ratio' => '9:16',
            'resolution' => '1080x1920',
            'width' => 1080,
            'height' => 1920,
            'orientation' => 'Dọc (Portrait)',
            'label' => '9:16 (Dọc 1080x1920 - TikTok/Shopee)',
        ];
    }
}

