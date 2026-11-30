<?php

namespace App\Models;

use App\Data\AccountSettingsData;
use App\Data\BrandVoiceProfileData;
use App\Enums\AccountType;
use App\Enums\SocialPlatform;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SocialAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\HasActivity;

/**
 * @property int $id
 * @property int $user_id
 * @property SocialPlatform $platform
 * @property string $platform_account_id
 * @property string $handle
 * @property string $display_name
 * @property string|null $avatar_url
 * @property AccountType $account_type
 * @property string $access_token
 * @property string|null $refresh_token
 * @property CarbonImmutable|null $token_expires_at
 * @property array<int, string>|null $token_scopes
 * @property bool $needs_reauth
 * @property CarbonImmutable|null $reauth_alerted_at
 * @property AccountSettingsData $settings
 * @property BrandVoiceProfileData $brand_voice
 * @property bool $is_active
 * @property bool $is_paused
 * @property CarbonImmutable|null $paused_at
 * @property CarbonImmutable|null $last_gap_fill_at
 * @property CarbonImmutable|null $last_webhook_at
 * @property CarbonImmutable|null $last_weekly_digest_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, TelegramConnection> $telegramConnections
 * @property-read Collection<int, AiUsageLog> $aiUsageLogs
 */
#[Fillable([
    'user_id',
    'platform',
    'platform_account_id',
    'handle',
    'display_name',
    'avatar_url',
    'account_type',
    'access_token',
    'refresh_token',
    'token_expires_at',
    'token_scopes',
    'needs_reauth',
    'reauth_alerted_at',
    'settings',
    'brand_voice',
    'is_active',
    'is_paused',
    'paused_at',
    'last_gap_fill_at',
    'last_webhook_at',
    'last_weekly_digest_at',
])]
#[Hidden(['access_token', 'refresh_token'])]
class SocialAccount extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<SocialAccountFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'account_type' => AccountType::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
            'token_scopes' => 'array',
            'needs_reauth' => 'boolean',
            'reauth_alerted_at' => 'immutable_datetime',
            'settings' => AccountSettingsData::class,
            'brand_voice' => BrandVoiceProfileData::class,
            'is_active' => 'boolean',
            'is_paused' => 'boolean',
            'paused_at' => 'immutable_datetime',
            'last_gap_fill_at' => 'immutable_datetime',
            'last_webhook_at' => 'immutable_datetime',
            'last_weekly_digest_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<TelegramConnection, $this>
     */
    public function telegramConnections(): HasMany
    {
        return $this->hasMany(TelegramConnection::class);
    }

    /**
     * @return HasMany<AiUsageLog, $this>
     */
    public function aiUsageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }
}
