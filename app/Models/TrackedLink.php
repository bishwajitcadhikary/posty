<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\TrackedLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_post_id
 * @property string $code
 * @property string $target_url
 * @property int $clicks
 * @property CarbonImmutable|null $last_clicked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialPost $socialPost
 */
#[Fillable([
    'user_id',
    'social_post_id',
    'code',
    'target_url',
    'clicks',
    'last_clicked_at',
])]
class TrackedLink extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<TrackedLinkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clicks' => 'integer',
            'last_clicked_at' => 'immutable_datetime',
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
