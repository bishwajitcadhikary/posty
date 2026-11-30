<?php

namespace App\Http\Middleware;

use App\Models\TelegramBot;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $webhookKey = (string) $request->route('webhook_key', '');

        if ($webhookKey === '') {
            abort(401, 'Missing Telegram webhook key.');
        }

        $bot = TelegramBot::query()->where('webhook_key', $webhookKey)->first();

        if ($bot === null) {
            abort(401, 'Unknown Telegram bot.');
        }

        $expectedSecret = $bot->webhook_secret ?: (string) config('posty.telegram.webhook_secret', '');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret === '' || $providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            abort(401, 'Invalid Telegram webhook secret token.');
        }

        $request->attributes->set('telegraph_bot', $bot);

        return $next($request);
    }
}
