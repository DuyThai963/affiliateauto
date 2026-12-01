<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoSeries extends Model
{
    use HasFactory;

    protected $table = 'video_series';

    protected $fillable = [
        'channel_id',
        'title',
        'total_episodes',
        'episode_duration_seconds',
        'story_premise',
        'character_bible',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_episodes' => 'integer',
            'episode_duration_seconds' => 'integer',
        ];
    }

    /**
     * Get the channel that owns this series.
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    /**
     * Get all episode video tasks belonging to this series.
     */
    public function videoTasks(): HasMany
    {
        return $this->hasMany(VideoTask::class, 'series_id')->orderBy('episode_number');
    }
}
