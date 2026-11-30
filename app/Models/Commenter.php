<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\CommenterFactory;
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
 * @property string $platform_user_id
 * @property string $handle
 * @property string $display_name
 * @property string|null $profile_url
 * @property int $interaction_count
 * @property CarbonImmutable|null $last_interacted_at
 * @property string|null $sentiment_summary
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read Collection<int, SocialComment> $comments
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'platform_user_id',
    'handle',
    'display_name',
    'profile_url',
    'interaction_count',
    'last_interacted_at',
    'sentiment_summary',
    'notes',
])]
class Commenter extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<CommenterFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interaction_count' => 'integer',
            'last_interacted_at' => 'immutable_datetime',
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
     * @return HasMany<SocialComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(SocialComment::class);
    }
}
