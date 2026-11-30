<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\PostMetricSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_post_id
 * @property int $impressions
 * @property int $likes
 * @property int $replies
 * @property int $reposts
 * @property int $link_clicks
 * @property float $engagement_rate
 * @property CarbonImmutable $captured_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialPost $socialPost
 */
#[Fillable([
    'user_id',
    'social_post_id',
    'impressions',
    'likes',
    'replies',
    'reposts',
    'link_clicks',
    'engagement_rate',
    'captured_at',
])]
class PostMetricSnapshot extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<PostMetricSnapshotFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'impressions' => 'integer',
            'likes' => 'integer',
            'replies' => 'integer',
            'reposts' => 'integer',
            'link_clicks' => 'integer',
            'engagement_rate' => 'float',
            'captured_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SocialPost, $this>
     */
    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }
}
