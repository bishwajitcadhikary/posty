<?php

namespace App\Http\Controllers;

use App\Enums\CommentIntent;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommentController extends Controller
{
    public function index(Request $request): Response
    {
        $accountId = $request->integer('account_id') ?: null;
        $intent = $request->string('intent')->toString() ?: null;
        $state = $request->string('state')->toString() ?: null;

        $comments = SocialComment::query()
            ->with([
                'socialAccount:id,platform,handle',
                'socialPost:id,permalink,body',
                'commenter:id,handle,display_name,interaction_count',
                'drafts' => fn ($q) => $q->orderByDesc('version'),
            ])
            ->when($accountId !== null, fn ($q) => $q->where('social_account_id', $accountId))
            ->when($intent !== null, fn ($q) => $q->where('intent', $intent))
            ->when($state !== null, fn ($q) => $q->whereHas('drafts', fn ($dq) => $dq->where('state', $state)))
            ->orderByDesc('commented_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (SocialComment $comment): array => [
                'id' => $comment->id,
                'account_handle' => $comment->socialAccount->handle,
                'platform' => $comment->socialAccount->platform->value,
                'platform_label' => $comment->socialAccount->platform->label(),
                'post_permalink' => $comment->socialPost->permalink,
                'post_excerpt' => str($comment->socialPost->body)->limit(80)->toString(),
                'commenter_handle' => $comment->commenter->handle,
                'commenter_interactions' => $comment->commenter->interaction_count,
                'body' => $comment->body,
                'intent' => $comment->intent?->value,
                'is_spam' => $comment->is_spam,
                'needs_priority_alert' => $comment->needs_priority_alert,
                'ingested_via' => $comment->ingested_via,
                'commented_at' => $comment->commented_at->toIso8601String(),
                'drafts' => $comment->drafts->map(fn ($draft): array => [
                    'id' => $draft->id,
                    'version' => $draft->version,
                    'state' => $draft->state->getValue(),
                    'state_label' => $draft->state->label(),
                    'tone_modifier' => $draft->tone_modifier,
                    'draft_text' => $draft->draft_text,
                    'final_text' => $draft->final_text,
                    'decision' => $draft->decision,
                    'expires_at' => $draft->expires_at->toIso8601String(),
                ])->all(),
            ]);

        return Inertia::render('comments/index', [
            'comments' => $comments,
            'accounts' => SocialAccount::query()->orderBy('handle')->get(['id', 'handle', 'platform']),
            'intents' => array_column(CommentIntent::cases(), 'value'),
            'filters' => [
                'account_id' => $accountId,
                'intent' => $intent,
                'state' => $state,
            ],
        ]);
    }
}
