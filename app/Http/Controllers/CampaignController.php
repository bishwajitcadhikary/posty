<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateCampaignPostsJob;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Services\Social\PlatformDriverManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    public function __construct(
        private readonly PlatformDriverManager $drivers,
    ) {}

    public function create(): Response
    {
        Gate::authorize('viewAny', Campaign::class);

        $accounts = SocialAccount::query()
            ->where('is_active', true)
            ->orderBy('handle')
            ->get()
            ->map(function (SocialAccount $account): array {
                $caps = $this->drivers->driver($account->platform)->capabilities();

                return [
                    'id' => $account->id,
                    'handle' => $account->handle,
                    'platform' => $account->platform->value,
                    'platform_label' => $account->platform->label(),
                    'max_characters' => min($account->settings->post_max_characters, $caps->maxPostCharacters),
                ];
            });

        $campaigns = Campaign::query()
            ->withCount('posts')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (Campaign $campaign): array => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'status' => $campaign->status,
                'posts_count' => $campaign->posts_count,
                'created_at' => $campaign->created_at?->toIso8601String(),
            ]);

        return Inertia::render('campaigns/create', [
            'accounts' => $accounts,
            'campaigns' => $campaigns,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Campaign::class);

        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'core_brief' => ['required', 'string', 'max:5000'],
            'source_url' => ['nullable', 'url', 'max:2048'],
            'social_account_ids' => ['required', 'array', 'min:1'],
            'social_account_ids.*' => ['integer'],
        ]);

        /** @var array<int, int> $accountIds */
        $accountIds = SocialAccount::query()
            ->whereIn('id', array_map('intval', $validated['social_account_ids']))
            ->pluck('id')
            ->all();

        abort_if($accountIds === [], 422);

        $campaign = Campaign::create([
            'user_id' => $user->id,
            'title' => $validated['title'],
            'core_brief' => $validated['core_brief'],
            'source_url' => $validated['source_url'] ?? null,
            'status' => 'drafting',
        ]);

        GenerateCampaignPostsJob::dispatch($campaign->id, $user->id, $accountIds);

        return back()->with('status', 'Campaign repurposing queued.');
    }
}
