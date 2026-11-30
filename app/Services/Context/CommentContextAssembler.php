<?php

namespace App\Services\Context;

use App\Models\BrandVoiceExample;
use App\Models\SocialComment;
use App\Services\Vector\VectorSearchService;
use Laravel\Ai\Embeddings;
use Throwable;

class CommentContextAssembler
{
    public function __construct(
        private readonly VectorSearchService $vectorSearch,
    ) {}

    /**
     * Assemble 100% local context from PostgreSQL/SQLite without outbound social API calls.
     *
     * @return array{
     *     post_body: string,
     *     post_alt_text: ?string,
     *     thread_history: array<int, array{handle: string, body: string, depth: int}>,
     *     commenter_history: array{handle: string, interaction_count: int, notes: ?string, prior_comments: array<int, string>},
     *     voice_examples: array<int, array{type: string, context: string, original: string, final: ?string}>
     * }
     */
    public function assemble(SocialComment $comment): array
    {
        $comment->loadMissing(['socialPost', 'commenter', 'socialAccount']);

        $rootId = $comment->root_comment_id ?? $comment->id;

        $threadComments = SocialComment::query()
            ->with('commenter')
            ->where('root_comment_id', $rootId)
            ->orderBy('commented_at')
            ->orderBy('id')
            ->limit(15)
            ->get()
            ->map(fn (SocialComment $item): array => [
                'handle' => $item->commenter->handle,
                'body' => $item->body,
                'depth' => $item->depth,
            ])
            ->all();

        $priorComments = SocialComment::query()
            ->where('social_account_id', $comment->social_account_id)
            ->where('commenter_id', $comment->commenter_id)
            ->where('id', '!=', $comment->id)
            ->orderByDesc('commented_at')
            ->limit(5)
            ->pluck('body')
            ->all();

        $voiceExamples = $this->relevantVoiceExamples($comment);

        return [
            'post_body' => $comment->socialPost->body,
            'post_alt_text' => $comment->socialPost->alt_text,
            'thread_history' => $threadComments,
            'commenter_history' => [
                'handle' => $comment->commenter->handle,
                'interaction_count' => $comment->commenter->interaction_count,
                'notes' => $comment->commenter->notes,
                'prior_comments' => $priorComments,
            ],
            'voice_examples' => $voiceExamples,
        ];
    }

    /**
     * @return array<int, array{type: string, context: string, original: string, final: ?string}>
     */
    private function relevantVoiceExamples(SocialComment $comment): array
    {
        $baseQuery = BrandVoiceExample::query()
            ->where('social_account_id', $comment->social_account_id);

        try {
            $embeddingResponse = Embeddings::for([$comment->body])->generate();
            $vector = $embeddingResponse->embeddings[0] ?? null;

            if (is_array($vector) && $vector !== []) {
                $similar = $this->vectorSearch->similar(
                    (clone $baseQuery),
                    'embedding',
                    $vector,
                    minSimilarity: 0.65,
                    limit: 5,
                );

                if ($similar->isNotEmpty()) {
                    return $similar->map(fn (BrandVoiceExample $ex): array => [
                        'type' => $ex->example_type,
                        'context' => $ex->context_snippet,
                        'original' => $ex->original_draft,
                        'final' => $ex->final_text,
                    ])->all();
                }
            }
        } catch (Throwable) {
            // Fall back to recent examples when embeddings are unconfigured.
        }

        return $baseQuery
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (BrandVoiceExample $ex): array => [
                'type' => $ex->example_type,
                'context' => $ex->context_snippet,
                'original' => $ex->original_draft,
                'final' => $ex->final_text,
            ])
            ->all();
    }
}
