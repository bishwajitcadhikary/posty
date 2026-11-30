<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\TelegramConnectionFactory;
use DefStudio\Telegraph\Models\TelegraphChat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $social_account_id
 * @property int $telegraph_bot_id
 * @property int|null $telegraph_chat_id
 * @property array<int, int>|null $authorized_telegram_user_ids
 * @property string|null $pairing_code
 * @property CarbonImmutable|null $pairing_expires_at
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount|null $socialAccount
 * @property-read TelegramBot|null $bot
 * @property-read TelegraphChat|null $chat
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'telegraph_bot_id',
    'telegraph_chat_id',
    'authorized_telegram_user_ids',
    'pairing_code',
    'pairing_expires_at',
    'is_active',
])]
class TelegramConnection extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<TelegramConnectionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'authorized_telegram_user_ids' => 'array',
            'pairing_expires_at' => 'immutable_datetime',
            'is_active' => 'boolean',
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
     * @return BelongsTo<TelegramBot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(TelegramBot::class, 'telegraph_bot_id');
    }

    /**
     * @return BelongsTo<TelegraphChat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(TelegraphChat::class, 'telegraph_chat_id');
    }

    public function isAuthorizedTelegramUser(int|string $telegramUserId): bool
    {
        /** @var array<int, int|string> $allowed */
        $allowed = $this->authorized_telegram_user_ids ?? [];

        return in_array((int) $telegramUserId, array_map('intval', $allowed), true);
    }
}
