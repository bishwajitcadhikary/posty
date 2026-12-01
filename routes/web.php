<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContentSourceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OAuthConnectionController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SocialAccountController;
use App\Http\Controllers\Telegram\WebhookController as TelegramWebhookController;
use App\Http\Controllers\TelegramConnectionController;
use App\Http\Controllers\TrackedLinkController;
use App\Http\Controllers\Webhooks\PlatformWebhookChallengeController;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Public Tracked Short Links
Route::get('l/{code}', [TrackedLinkController::class, 'redirect'])->name('tracked-links.redirect');

// Inbound Social Platform Webhooks (Signature-verified, CSRF-exempt)
Route::get('webhooks/{platform}', PlatformWebhookChallengeController::class)->name('webhooks.challenge');
Route::webhooks('webhooks/threads', 'threads');
Route::webhooks('webhooks/instagram', 'instagram');
Route::webhooks('webhooks/facebook', 'facebook');
Route::webhooks('webhooks/x', 'x');
Route::webhooks('webhooks/linkedin', 'linkedin');

// Inbound Telegram Bot Webhook (webhook_key + VerifyTelegramWebhookSecret, CSRF-exempt)
Route::post('telegraph/{webhook_key}/webhook', TelegramWebhookController::class)
    ->middleware(VerifyTelegramWebhookSecret::class)
    ->name('telegraph.webhook');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    Route::get('accounts', [SocialAccountController::class, 'index'])->name('accounts.index');
    Route::get('accounts/{account}', [SocialAccountController::class, 'show'])->name('accounts.show');
    Route::patch('accounts/{account}/settings', [SocialAccountController::class, 'updateSettings'])->name('accounts.settings.update');
    Route::patch('accounts/{account}/brand-voice', [SocialAccountController::class, 'updateBrandVoice'])->name('accounts.brand-voice.update');
    Route::post('accounts/{account}/brand-voice/reanalyze', [SocialAccountController::class, 'reanalyzeBrandVoice'])->name('accounts.brand-voice.reanalyze');
    Route::post('accounts/{account}/toggle-pause', [SocialAccountController::class, 'togglePause'])->name('accounts.toggle-pause');

    Route::get('oauth/{platform}/redirect', [OAuthConnectionController::class, 'redirect'])->name('oauth.redirect');
    Route::get('oauth/{platform}/callback', [OAuthConnectionController::class, 'callback'])->name('oauth.callback');
    Route::delete('accounts/{account}', [OAuthConnectionController::class, 'disconnect'])->name('accounts.disconnect');

    Route::post('accounts/{account}/telegram/pair', [TelegramConnectionController::class, 'generatePairingCode'])->name('telegram.pair');
    Route::patch('telegram/connections/{connection}/approvers', [TelegramConnectionController::class, 'updateAuthorizedUsers'])->name('telegram.approvers.update');
    Route::post('telegram/bots', [TelegramConnectionController::class, 'registerCustomBot'])->name('telegram.bots.store');
    Route::delete('telegram/connections/{connection}', [TelegramConnectionController::class, 'destroy'])->name('telegram.connections.destroy');

    Route::get('sources', [ContentSourceController::class, 'index'])->name('sources.index');
    Route::post('sources', [ContentSourceController::class, 'store'])->name('sources.store');
    Route::post('topics/{topic}/draft', [ContentSourceController::class, 'draftTopic'])->name('topics.draft');
    Route::delete('sources/{source}', [ContentSourceController::class, 'destroy'])->name('sources.destroy');

    Route::get('campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');

    Route::get('posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('comments', [CommentController::class, 'index'])->name('comments.index');
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});

require __DIR__.'/settings.php';
