<?php

namespace App\Http\Controllers;

use App\Jobs\DiscoverAccountTopicsJob;
use App\Jobs\GenerateAutonomousPostJob;
use App\Models\ContentSource;
use App\Models\DiscoveredTopic;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContentSourceController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', ContentSource::class);

        $sources = ContentSource::query()
            ->with('socialAccount:id,handle,platform')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ContentSource $source): array => [
                'id' => $source->id,
                'account_handle' => $source->socialAccount->handle,
                'platform' => $source->socialAccount->platform->value,
                'type' => $source->type,
                'name' => $source->name,
                'url_or_query' => $source->url_or_query,
                'is_active' => $source->is_active,
                'last_fetched_at' => $source->last_fetched_at?->toIso8601String(),
            ]);

        $topics = DiscoveredTopic::query()
            ->with('socialAccount:id,handle,platform')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (DiscoveredTopic $topic): array => [
                'id' => $topic->id,
                'social_account_id' => $topic->social_account_id,
                'account_handle' => $topic->socialAccount->handle,
                'title' => $topic->title,
                'url' => $topic->url,
                'relevance_score' => $topic->relevance_score,
                'proposed_angle' => $topic->proposed_angle,
                'status' => $topic->status,
            ]);

        return Inertia::render('sources/index', [
            'sources' => $sources,
            'topics' => $topics,
            'accounts' => SocialAccount::query()->orderBy('handle')->get(['id', 'handle', 'platform']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ContentSource::class);

        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'social_account_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['rss', 'newsletter', 'subreddit', 'news_api', 'topic_keyword'])],
            'name' => ['required', 'string', 'max:120'],
            'url_or_query' => ['required', 'string', 'max:1024'],
        ]);

        $account = SocialAccount::query()->findOrFail((int) $validated['social_account_id']);
        Gate::authorize('update', $account);

        $source = ContentSource::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'type' => $validated['type'],
            'name' => $validated['name'],
            'url_or_query' => $validated['url_or_query'],
            'is_active' => true,
        ]);

        DiscoverAccountTopicsJob::dispatch($account->id, $user->id);

        return back()->with('status', "Source '{$source->name}' added.");
    }

    public function draftTopic(Request $request, DiscoveredTopic $topic): RedirectResponse
    {
        $account = SocialAccount::query()->findOrFail($topic->social_account_id);
        Gate::authorize('update', $account);

        GenerateAutonomousPostJob::dispatch($account->id, $account->user_id, $topic->id);

        return back()->with('status', 'Post generation queued.');
    }

    public function destroy(ContentSource $source): RedirectResponse
    {
        Gate::authorize('delete', $source);

        $source->delete();

        return back()->with('status', 'Source removed.');
    }
}
