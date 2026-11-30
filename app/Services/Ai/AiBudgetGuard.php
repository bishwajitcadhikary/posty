<?php

namespace App\Services\Ai;

use App\Exceptions\AiBudgetExceededException;
use App\Models\AiUsageLog;
use App\Models\SocialAccount;
use App\Services\Telegram\TelegramAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class AiBudgetGuard
{
    public function __construct(
        private readonly TelegramAlertService $alerts,
    ) {}

    public function ensureWithinBudget(SocialAccount $account): void
    {
        $month = CarbonImmutable::now()->format('Y-m');
        $cap = $account->settings->ai_monthly_spend_cap_usd;

        if ($cap <= 0) {
            throw new AiBudgetExceededException($account->id, 0.0, $cap);
        }

        $spent = $this->monthlySpend($account, $month);

        if ($spent >= $cap) {
            $this->sendCapReachedAlertOnce($account, $month, $spent, $cap);

            throw new AiBudgetExceededException($account->id, $spent, $cap);
        }
    }

    public function recordUsage(
        SocialAccount $account,
        string $agentName,
        string $provider,
        string $model,
        string $operation,
        int $promptTokens,
        int $completionTokens,
        int $cachedTokens = 0,
        int $imageCount = 0,
    ): AiUsageLog {
        $month = CarbonImmutable::now()->format('Y-m');
        $costUsd = $this->calculateCostUsd($model, $promptTokens, $completionTokens, $cachedTokens, $imageCount);

        $log = AiUsageLog::withoutTenantScope()->create([
            'user_id' => $account->user_id,
            'social_account_id' => $account->id,
            'agent_name' => $agentName,
            'provider' => $provider,
            'model' => $model,
            'operation' => $operation,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'cached_tokens' => $cachedTokens,
            'image_count' => $imageCount,
            'cost_usd' => $costUsd,
            'usage_month' => $month,
        ]);

        $this->checkWarningThreshold($account, $month);

        return $log;
    }

    public function monthlySpend(SocialAccount $account, ?string $month = null): float
    {
        $month ??= CarbonImmutable::now()->format('Y-m');

        return (float) AiUsageLog::withoutTenantScope()
            ->where('social_account_id', $account->id)
            ->where('usage_month', $month)
            ->sum('cost_usd');
    }

    public function calculateCostUsd(
        string $model,
        int $promptTokens,
        int $completionTokens,
        int $cachedTokens = 0,
        int $imageCount = 0,
    ): float {
        /** @var array<string, float> $defaults */
        $defaults = config('ai_pricing.default_model', []);
        /** @var array<string, float> $rates */
        $rates = config("ai_pricing.models.{$model}", []);

        $inputRate = (float) ($rates['input_per_1m'] ?? $defaults['input_per_1m'] ?? 0.15);
        $outputRate = (float) ($rates['output_per_1m'] ?? $defaults['output_per_1m'] ?? 0.60);
        $cachedRate = (float) ($rates['cached_input_per_1m'] ?? $defaults['cached_input_per_1m'] ?? 0.075);
        $imageRate = (float) ($rates['image_per_unit'] ?? $defaults['image_per_unit'] ?? 0.04);

        $uncachedPrompt = max(0, $promptTokens - $cachedTokens);

        $cost = ($uncachedPrompt / 1_000_000) * $inputRate
            + ($cachedTokens / 1_000_000) * $cachedRate
            + ($completionTokens / 1_000_000) * $outputRate
            + ($imageCount * $imageRate);

        return round($cost, 6);
    }

    private function checkWarningThreshold(SocialAccount $account, string $month): void
    {
        $cap = $account->settings->ai_monthly_spend_cap_usd;
        $thresholdPercent = $account->settings->ai_warning_threshold_percent;

        if ($cap <= 0 || $thresholdPercent <= 0) {
            return;
        }

        $spent = $this->monthlySpend($account, $month);
        $percent = ($spent / $cap) * 100;

        if ($percent < $thresholdPercent) {
            return;
        }

        $cacheKey = "ai:budget_warning:{$account->id}:{$month}";

        if (Cache::add($cacheKey, true, CarbonImmutable::now()->endOfMonth())) {
            $this->alerts->sendAccountAlert(
                $account,
                sprintf(
                    "⚠️ <b>AI Budget Warning (%d%%)</b>\nAccount: <b>@%s</b>\nSpent: $%.4f / $%.2f for %s.",
                    (int) round($percent),
                    $account->handle,
                    $spent,
                    $cap,
                    $month,
                ),
            );
        }
    }

    private function sendCapReachedAlertOnce(SocialAccount $account, string $month, float $spent, float $cap): void
    {
        $cacheKey = "ai:budget_cap:{$account->id}:{$month}";

        if (Cache::add($cacheKey, true, CarbonImmutable::now()->endOfMonth())) {
            $this->alerts->sendAccountAlert(
                $account,
                sprintf(
                    "🛑 <b>AI Monthly Spend Cap Reached</b>\nAccount: <b>@%s</b>\nSpent: $%.4f / $%.2f for %s. AI generation is paused until next month or until you raise the cap.",
                    $account->handle,
                    $spent,
                    $cap,
                    $month,
                ),
            );
        }
    }
}
