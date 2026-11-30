<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Models\TelegramBot;
use DefStudio\Telegraph\Handlers\WebhookHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $webhook_key): Response
    {
        /** @var TelegramBot $bot */
        $bot = $request->attributes->get('telegraph_bot')
            ?? TelegramBot::query()->where('webhook_key', $webhook_key)->firstOrFail();

        /** @var class-string<WebhookHandler> $handlerClass */
        $handlerClass = config('telegraph.webhook.handler');

        /** @var WebhookHandler $handler */
        $handler = app($handlerClass);
        $handler->handle($request, $bot);

        return response()->noContent();
    }
}
