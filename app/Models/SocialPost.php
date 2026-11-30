<?php

namespace App\Models;

use App\Enums\PillarFormat;
use App\Models\Concerns\BelongsToTenant;
use App\States\SocialPost\SocialPostState;
use Carbon\CarbonImmutable;
use Database\Factories\SocialPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\ModelStates\HasStates;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property int|null $campaign_id
 * @property string $origin
 * @property string|null $platform_post_id
 * @property string|null $permalink
 * @property SocialPostState $state
 * @property PillarFormat|null $pillar_format
 * @property string $language
 * @property string $body
 * @property string|null $first_comment_url
 * @property string|null $first_comment_platform_id
 * @property string|null $media_prompt
 * @property string|null $alt_text
 * @property array<int, float>|null $embedding
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property string $idempotency_key
 * @property int|null $telegram_message_id
 * @property int|null $edit_prompt_message_id
 * @property bool $awaiting_edit_reply
 * @property int|null $source_topic_id
 * @property int|null $recycled_from_post_id
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read Collection<int, SocialComment> $comments
 * @property-read Collection<int, PostMetricSnapshot> $metricSnapshots
 * @property-read Collection<int, TrackedLink> $trackedLinks
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'campaign_id',
    'origin',
    'platform_post_id',
    'permalink',
    'state',
    'pillar_format',
    'language',
    'body',
    'first_comment_url',
    'first_comment_platform_id',
    'media_prompt',
    'alt_text',
    'embedding',
    'scheduled_for',
    'published_at',
    'expires_at',
    'idempotency_key',
    'telegram_message_id',
    'edit_prompt_message_id',
    'awaiting_edit_reply',
    'source_topic_id',
    'recycled_from_post_id',
    'metadata',
])]
class SocialPost extends Model implements HasMedia
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<SocialPostFactory> */
    use HasFactory;

    use HasStates;
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('media')
            ->useDisk((string) config('media-library.disk_name', 'media'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => SocialPostState::class,
            'pillar_format' => PillarFormat::class,
            'embedding' => DB::getDriverName() === 'pgsql' ? AsVector::class : 'array',
            'scheduled_for' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'awaiting_edit_reply' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return HasMany<SocialComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(SocialComment::class);
    }

    /**
     * @return HasMany<PostMetricSnapshot, $this>
     */
    public function metricSnapshots(): HasMany
    {
        return $this->hasMany(PostMetricSnapshot::class);
    }

    /**
     * @return HasMany<TrackedLink, $this>
     */
    public function trackedLinks(): HasMany
    {
        return $this->hasMany(TrackedLink::class);
    }
}
