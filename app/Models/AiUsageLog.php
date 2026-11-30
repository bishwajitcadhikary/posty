<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AiUsageLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property string $agent_name
 * @property string $provider
 * @property string $model
 * @property string $operation
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property int $cached_tokens
 * @property int $image_count
 * @property string $cost_usd
 * @property string $usage_month
 * @property CarbonImmutable|null $created_at
 * @property-read SocialAccount $socialAccount
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'agent_name',
    'provider',
    'model',
    'operation',
    'prompt_tokens',
    'completion_tokens',
    'cached_tokens',
    'image_count',
    'cost_usd',
    'usage_month',
])]
class AiUsageLog extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<AiUsageLogFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'cached_tokens' => 'integer',
            'image_count' => 'integer',
            'cost_usd' => 'decimal:6',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
