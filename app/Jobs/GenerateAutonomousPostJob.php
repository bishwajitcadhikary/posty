<?php

namespace App\Jobs;

use App\Ai\Agents\PostDraftAgent;
use App\Enums\PillarFormat;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\DiscoveredTopic;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiProviderResolver;
use App\Services\Analytics\EngagementOptimizer;
use App\Services\Media\VisualCardRenderer;
use App\Services\Social\PlatformDriverManager;
use App\States\SocialPost\Approved;
use App\States\SocialPost\PendingApproval;
use App\States\SocialPost\Published;
use App\States\SocialPost\Publishing;
use App\States\SocialPost\Scheduled;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Throwable;

class GenerateAutonomousPostJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
        public readonly ?int $discoveredTopicId = null,
    ) {
        $this->onQueue('ai-drafting');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(
        AiProviderResolver $resolver,
        PlatformDriverManager $drivers,
        VisualCardRenderer $renderer,
    ): void {
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account === null || ! $account->is_active || $account->is_paused) {
            return;
        }

        $tz = $account->settings->timezone;
        $dayStartUtc = CarbonImmutable::now($tz)->startOfDay()->utc();
        $dayEndUtc = CarbonImmutable::now($tz)->endOfDay()->utc();

        $todayCount = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->where('origin', 'autonomous')
            ->whereBetween('created_at', [$dayStartUtc, $dayEndUtc])
            ->whereIn('state', [
                PendingApproval::$name,
                Scheduled::$name,
                Approved::$name,
                Publishing::$name,
                Published::$name,
            ])
            ->count();

        if ($todayCount >= $account->settings->daily_new_post_limit) {
            return;
        }

        $topic = $this->discoveredTopicId !== null
            ? DiscoveredTopic::query()->find($this->discoveredTopicId)
            : DiscoveredTopic::query()
                ->where('social_account_id', $account->id)
                ->where('status', 'queued')
                ->orderByDesc('relevance_score')
                ->orderByDesc('id')
                ->first();

        if ($topic === null) {
            return;
        }

        $pillar = $this->selectNextPillar($account);
        $capabilities = $drivers->driver($account->platform)->capabilities();
        $maxChars = min($account->settings->post_max_characters, $capabilities->maxPostCharacters);

        $prompt = "Topic Title: {$topic->title}\nSummary: {$topic->summary}\nProposed Angle: {$topic->proposed_angle}\nSource URL: {$topic->url}";

        $response = $resolver->withAccountProvider(
            $account,
            fn (?string $provider) => (new PostDraftAgent($account, $pillar, $maxChars))
                ->prompt($prompt, provider: $provider),
        );

        $rawBody = (string) ($response['body'] ?? '');
        $firstCommentUrl = $response['first_comment_url'] ?? $topic->url;

        // Strip any accidental inline URLs from main body to protect algorithmic reach
        $cleanBody = trim((string) preg_replace('/https?:\/\/\S+/i', '', $rawBody));
        $cleanBody = trim((string) preg_replace('/\s{2,}/', ' ', $cleanBody));
        $cleanBody = Str::limit($cleanBody, $maxChars, '');

        $post = SocialPost::create([
            'user_id' => $account->user_id,
            'social_account_id' => $account->id,
            'origin' => 'autonomous',
            'state' => PendingApproval::class,
            'pillar_format' => $pillar,
            'language' => $account->settings->default_language,
            'body' => $cleanBody,
            'first_comment_url' => is_string($firstCommentUrl) && $firstCommentUrl !== '' ? $firstCommentUrl : null,
            'media_prompt' => isset($response['visual_payload']) ? (string) $response['visual_payload'] : null,
            'alt_text' => isset($response['alt_text']) ? (string) $response['alt_text'] : null,
            'embedding' => $this->embed($cleanBody),
            'expires_at' => CarbonImmutable::now()->addHours($account->settings->approval_timeout_hours),
            'idempotency_key' => Str::uuid()->toString(),
            'source_topic_id' => $topic->id,
        ]);

        $topic->update(['status' => 'drafted']);

        $strategy = (string) ($response['visual_strategy'] ?? 'none');
        $payload = (string) ($response['visual_payload'] ?? '');

        if ($strategy !== 'none' && $payload !== '') {
            $renderer->attachVisual($post, $strategy, $payload);
        }

        SendPostApprovalCardJob::dispatch($post->id, $account->user_id);
    }

    private function selectNextPillar(SocialAccount $account): PillarFormat
    {
        $lastPillar = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('pillar_format')
            ->orderByDesc('id')
            ->value('pillar_format');

        $lastFormat = $lastPillar instanceof PillarFormat
            ? $lastPillar
            : (is_string($lastPillar) ? PillarFormat::tryFrom($lastPillar) : null);

        return app(EngagementOptimizer::class)
            ->recommendedPillarFormat($account, $lastFormat);
    }

    /**
     * @return array<int, float>|null
     */
    private function embed(string $text): ?array
    {
        try {
            $response = Embeddings::for([$text])->generate();
            $vector = $response->embeddings[0] ?? null;

            return is_array($vector) ? array_map('floatval', $vector) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
