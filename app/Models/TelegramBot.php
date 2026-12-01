<?php

namespace App\Models;

use Database\Factories\TelegramBotFactory;
use DefStudio\Telegraph\Database\Factories\TelegraphBotFactory;
use DefStudio\Telegraph\Models\TelegraphBot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int|null $user_id
 * @property string|null $webhook_key
 * @property string|null $webhook_secret
 * @property bool $is_system_default
 */
class TelegramBot extends TelegraphBot
{
    protected $table = 'telegraph_bots';

    protected $fillable = [
        'user_id',
        'token',
        'name',
        'webhook_key',
        'webhook_secret',
        'is_system_default',
    ];

    protected $hidden = [
        'token',
        'webhook_secret',
    ];

    protected static function newFactory(): TelegraphBotFactory
    {
        return TelegramBotFactory::new();
    }

    public static function booted(): void
    {
        parent::booted();

        static::creating(function (TelegramBot $bot): void {
            if (empty($bot->webhook_key)) {
                $bot->webhook_key = Str::uuid()->toString();
            }

            if (empty($bot->webhook_secret)) {
                $bot->webhook_secret = Str::random(40);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'is_system_default' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'webhook_key';
    }

    public function webhookUrl(): string
    {
        return route('telegraph.webhook', ['webhook_key' => $this->webhook_key]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TelegramConnection, $this>
     */
    public function connections(): HasMany
    {
        return $this->hasMany(TelegramConnection::class, 'telegraph_bot_id');
    }
}
