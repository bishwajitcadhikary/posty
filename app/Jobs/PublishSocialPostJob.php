<?php

namespace App\Jobs;

use App\Data\PublishPostPayload;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\BrandVoiceExample;
use App\Models\SocialPost;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use App\States\SocialPost\Approved;
use App\States\SocialPost\Failed;
use App\States\SocialPost\Published;
use App\States\SocialPost\Publishing;
use App\States\SocialPost\Scheduled;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishSocialPostJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 120, 300];

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $socialPostId,
        public readonly int $userId,
    ) {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return 'publish-post:'.$this->socialPostId;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(PlatformDriverManager $drivers, TelegramAlertService $alerts): void
    {
        $post = DB::transaction(function (): ?SocialPost {
            $locked = SocialPost::query()
                ->with('socialAccount')
                ->lockForUpdate()
                ->find($this->socialPostId);

            if ($locked === null) {
                return null;
            }

            if ($locked->state->equals(Published::class) || $locked->platform_post_id !== null) {
                return null;
            }

            if (
                $locked->state->equals(Approved::class)
                || $locked->state->equals(Scheduled::class)
                || $locked->state->equals(Failed::class)
            ) {
                $locked->state->transitionTo(Publishing::class);
            } elseif (! $locked->state->equals(Publishing::class)) {
                return null;
            }

            return $locked;
        });

        if ($post === null) {
            return;
        }

        $account = $post->socialAccount;
        $driver = $drivers->driver($account->platform);

        $mediaUrls = $post->getMedia('media')
            ->map(fn ($media): string => $media->getUrl())
            ->values()
            ->all();

        $published = $driver->publishPost($account, new PublishPostPayload(
            body: $post->body,
            mediaUrls: $mediaUrls,
            altText: $post->alt_text,
        ));

        DB::transaction(function () use ($post, $published): void {
            $post->platform_post_id = $published->platformId;
            $post->permalink = $published->permalink;
            $post->published_at = $published->publishedAt ?? CarbonImmutable::now();
            $post->state->transitionTo(Published::class);
            $post->save();

            BrandVoiceExample::create([
                'user_id' => $post->user_id,
                'social_account_id' => $post->social_account_id,
                'example_type' => ($post->metadata['edited'] ?? false) ? 'post_edited' : 'post_approved',
                'context_snippet' => $post->pillar_format !== null ? $post->pillar_format->value : 'autonomous',
                'original_draft' => $post->body,
                'final_text' => $post->body,
            ]);

            activity('publishing')
                ->performedOn($post)
                ->withProperties(['platform_post_id' => $published->platformId])
                ->log('Published social post');
        });

        if ($post->first_comment_url !== null && $post->first_comment_url !== '' && $driver->capabilities()->supportsFirstComment) {
            AttachFirstCommentLinkJob::dispatch($post->id, $post->user_id);
        }

        $link = $published->permalink ? "\nLink: {$published->permalink}" : '';
        $alerts->sendAccountAlert(
            $account,
            "✅ <b>Post Published</b>\nAccount: <b>@{$account->handle}</b> ({$account->platform->label()}){$link}",
        );
    }

    public function failed(?Throwable $exception): void
    {
        $post = SocialPost::withoutTenantScope()->with('socialAccount')->find($this->socialPostId);

        if ($post === null) {
            return;
        }

        if ($post->state->equals(Publishing::class)) {
            $post->state->transitionTo(Failed::class);
        }

        app(TelegramAlertService::class)->sendAccountAlert(
            $post->socialAccount,
            "❌ <b>Post Publish Failed</b>\nAccount: <b>@{$post->socialAccount->handle}</b>\nError: "
            .e($exception?->getMessage() ?? 'Unknown error'),
        );
    }
}
