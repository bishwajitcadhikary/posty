<?php

namespace App\Ai\Middleware;

use App\Models\SocialAccount;
use App\Services\Ai\AiBudgetGuard;
use Closure;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\PendingStep;

class MeterAndGuardAiUsage
{
    public function __construct(
        private readonly SocialAccount $account,
        private readonly string $operation,
        private readonly string $agentName,
    ) {}

    public function handle(PendingStep $step, Closure $next): mixed
    {
        $guard = app(AiBudgetGuard::class);
        $guard->ensureWithinBudget($this->account);

        return $next($step)->then(function (StepResponse $response) use ($guard, $step): StepResponse {
            $guard->recordUsage(
                account: $this->account,
                agentName: $this->agentName,
                provider: $response->meta->provider ?? $step->provider,
                model: $response->meta->model ?? $step->model,
                operation: $this->operation,
                promptTokens: $response->usage->inputTokens,
                completionTokens: $response->usage->outputTokens,
                cachedTokens: $response->usage->cacheReadInputTokens ?? 0,
            );

            return $response;
        });
    }
}
