<?php

namespace App\Services\Content;

use App\Ai\Agents\CrossPlatformRepurposeAgent;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiProviderResolver;
use App\Services\Media\VisualCardRenderer;
use App\Services\Social\PlatformDriverManager;
use App\States\SocialPost\PendingApproval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CrossPlatformRepurposer
{
    public function __construct(
        private readonly AiProviderResolver $resolver,
        private readonly PlatformDriverManager $drivers,
        private readonly VisualCardRenderer $renderer,
    ) {}

    /**
     * @param  Collection<int, SocialAccount>  $accounts
     * @return Collection<int, SocialPost>
     */
    public function repurpose(Campaign $campaign, Collection $accounts): Collection
    {
        if ($accounts->isEmpty()) {
            return collect();
        }

        /** @var SocialAccount $billingAccount */
        $billingAccount = $accounts->first();

        $targets = $accounts->map(function (SocialAccount $account): array {
            $caps = $this->drivers->driver($account->platform)->capabilities();
            $maxChars = min($account->settings->post_max_characters, $caps->maxPostCharacters);

            return [
                'social_account_id' => $account->id,
                'platform' => $account->platform->value,
                'handle' => $account->handle,
                'max_characters' => $maxChars,
                'brand_voice' => $account->brand_voice->tone_summary,
                'language' => $account->settings->default_language,
            ];
        })->values()->all();

        $prompt = json_encode([
            'title' => $campaign->title,
            'core_brief' => $campaign->core_brief,
            'source_url' => $campaign->source_url,
            'targets' => $targets,
        ], JSON_UNESCAPED_UNICODE) ?: $campaign->core_brief;

        $response = $this->resolver->withAccountProvider(
            $billingAccount,
            fn (?string $provider) => (new CrossPlatformRepurposeAgent($billingAccount))
                ->prompt($prompt, provider: $provider),
        );

        /** @var array<int, array<string, mixed>> $variants */
        $variants = is_array($response['variants'] ?? null) ? $response['variants'] : [];
        $accountsById = $accounts->keyBy('id');
        $created = collect();

        foreach ($variants as $variant) {
            $accountId = (int) ($variant['social_account_id'] ?? 0);
            $account = $accountsById->get($accountId);

            if ($account === null) {
                continue;
            }

            $caps = $this->drivers->driver($account->platform)->capabilities();
            $maxChars = min($account->settings->post_max_characters, $caps->maxPostCharacters);

            $rawBody = (string) ($variant['body'] ?? '');
            $cleanBody = trim((string) preg_replace('/https?:\/\/\S+/i', '', $rawBody));
            $cleanBody = trim((string) preg_replace('/\s{2,}/', ' ', $cleanBody));
            $cleanBody = Str::limit($cleanBody, $maxChars, '');

            $post = SocialPost::create([
                'user_id' => $campaign->user_id,
                'social_account_id' => $account->id,
                'campaign_id' => $campaign->id,
                'origin' => 'repurposed',
                'state' => PendingApproval::class,
                'language' => $account->settings->default_language,
                'body' => $cleanBody,
                'first_comment_url' => $variant['first_comment_url'] ?? $campaign->source_url,
                'media_prompt' => isset($variant['visual_payload']) ? (string) $variant['visual_payload'] : null,
                'alt_text' => isset($variant['alt_text']) ? (string) $variant['alt_text'] : null,
                'expires_at' => CarbonImmutable::now()->addHours($account->settings->approval_timeout_hours),
                'idempotency_key' => Str::uuid()->toString(),
            ]);

            $strategy = (string) ($variant['visual_strategy'] ?? 'none');
            $payload = (string) ($variant['visual_payload'] ?? '');
            if ($strategy !== 'none' && $payload !== '') {
                $this->renderer->attachVisual($post, $strategy, $payload);
            }

            $created->push($post);
        }

        $campaign->update(['status' => 'pending_approval']);

        return $created;
    }
}
