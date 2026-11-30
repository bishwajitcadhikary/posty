<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\DiscoveredTopicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\HasActivity;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property int $content_source_id
 * @property string $canonical_url_hash
 * @property string $url
 * @property string $title
 * @property string $summary
 * @property string|null $raw_excerpt
 * @property float|null $relevance_score
 * @property string|null $proposed_angle
 * @property string $status
 * @property array<int, float>|null $embedding
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read ContentSource $contentSource
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'content_source_id',
    'canonical_url_hash',
    'url',
    'title',
    'summary',
    'raw_excerpt',
    'relevance_score',
    'proposed_angle',
    'status',
    'embedding',
    'published_at',
])]
class DiscoveredTopic extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<DiscoveredTopicFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relevance_score' => 'float',
            'embedding' => DB::getDriverName() === 'pgsql' ? AsVector::class : 'array',
            'published_at' => 'immutable_datetime',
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
     * @return BelongsTo<ContentSource, $this>
     */
    public function contentSource(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class);
    }
}
