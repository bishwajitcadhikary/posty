<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ContentSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\HasActivity;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property string $type
 * @property string $name
 * @property string $url_or_query
 * @property array<string, mixed>|null $config
 * @property bool $is_active
 * @property CarbonImmutable|null $last_fetched_at
 * @property string|null $etag
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read Collection<int, DiscoveredTopic> $topics
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'type',
    'name',
    'url_or_query',
    'config',
    'is_active',
    'last_fetched_at',
    'etag',
])]
class ContentSource extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<ContentSourceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_active' => 'boolean',
            'last_fetched_at' => 'immutable_datetime',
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
     * @return HasMany<DiscoveredTopic, $this>
     */
    public function topics(): HasMany
    {
        return $this->hasMany(DiscoveredTopic::class);
    }
}
