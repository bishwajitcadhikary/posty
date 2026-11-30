<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SocialPost::class);

        $accountId = $request->integer('account_id') ?: null;
        $state = $request->string('state')->toString() ?: null;

        $posts = SocialPost::query()
            ->with(['socialAccount:id,handle,platform', 'media'])
            ->when($accountId !== null, fn ($q) => $q->where('social_account_id', $accountId))
            ->when($state !== null, fn ($q) => $q->where('state', $state))
            ->orderByDesc('scheduled_for')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (SocialPost $post): array => [
                'id' => $post->id,
                'account_handle' => $post->socialAccount->handle,
                'platform_label' => $post->socialAccount->platform->label(),
                'origin' => $post->origin,
                'state' => $post->state->getValue(),
                'state_label' => $post->state->label(),
                'pillar_format' => $post->pillar_format?->value,
                'body' => $post->body,
                'first_comment_url' => $post->first_comment_url,
                'alt_text' => $post->alt_text,
                'media_url' => $post->getFirstMediaUrl('media') ?: null,
                'permalink' => $post->permalink,
                'scheduled_for' => $post->scheduled_for?->toIso8601String(),
                'published_at' => $post->published_at?->toIso8601String(),
            ]);

        return Inertia::render('posts/index', [
            'posts' => $posts,
            'accounts' => SocialAccount::query()->orderBy('handle')->get(['id', 'handle', 'platform']),
            'filters' => [
                'account_id' => $accountId,
                'state' => $state,
            ],
        ]);
    }
}
