<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\CommentDraft;
use App\Services\Telegram\ApprovalCardSender;
use App\States\CommentDraft\PendingApproval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendReplyApprovalCardJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $commentDraftId,
        public readonly int $userId,
    ) {
        $this->onQueue('telegram');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(ApprovalCardSender $sender): void
    {
        $draft = CommentDraft::query()->find($this->commentDraftId);

        if ($draft === null || ! $draft->state->equals(PendingApproval::class)) {
            return;
        }

        $sender->sendReplyCard($draft);
    }
}
