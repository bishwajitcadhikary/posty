<?php

namespace App\Services\Ai;

use App\Models\SocialAccount;
use App\Models\TenantAiCredential;
use Illuminate\Support\Str;

class AiProviderResolver
{
    /**
     * Register a tenant's BYO API key ephemerally for the duration of the callback,
     * falling back to system default provider configuration when none is configured.
     *
     * @template TReturn
     *
     * @param  callable(?string): TReturn  $callback
     * @return TReturn
     */
    public function withAccountProvider(SocialAccount $account, callable $callback): mixed
    {
        $preferred = $account->settings->preferred_ai_provider;

        $credential = TenantAiCredential::withoutTenantScope()
            ->where('user_id', $account->user_id)
            ->where('is_active', true)
            ->when($preferred !== null, fn ($q) => $q->where('provider', $preferred))
            ->first();

        if ($credential === null) {
            return $callback($preferred);
        }

        $ephemeralName = 'tenant_'.$credential->id.'_'.Str::random(8);
        $baseConfig = config("ai.providers.{$credential->provider->value}", []);

        config()->set("ai.providers.{$ephemeralName}", array_merge(
            is_array($baseConfig) ? $baseConfig : [],
            [
                'driver' => $credential->provider->value,
                'key' => $credential->api_key,
            ],
        ));

        try {
            return $callback($ephemeralName);
        } finally {
            config()->offsetUnset("ai.providers.{$ephemeralName}");
        }
    }
}
