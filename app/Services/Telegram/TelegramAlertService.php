<?php

namespace App\Services\Telegram;

use App\Models\SocialAccount;
use App\Models\TelegramConnection;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Support\Facades\Log;

class TelegramAlertService
{
    public function sendAccountAlert(SocialAccount $account, string $htmlMessage): bool
    {
        $connection = TelegramConnection::withoutTenantScope()
            ->with(['bot', 'chat'])
            ->where('user_id', $account->user_id)
            ->where('is_active', true)
            ->whereNotNull('telegraph_chat_id')
            ->orderByRaw('CASE WHEN social_account_id = ? THEN 0 ELSE 1 END', [$account->id])
            ->first();

        if ($connection === null || $connection->chat === null || $connection->bot === null) {
            Log::info('No paired Telegram chat available for account alert.', [
                'social_account_id' => $account->id,
            ]);

            return false;
        }

        Telegraph::chat($connection->chat)
            ->bot($connection->bot)
            ->html($htmlMessage)
            ->send();

        return true;
    }
}
