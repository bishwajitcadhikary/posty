<?php

namespace App\States\CommentDraft;

class PendingApproval extends CommentDraftState
{
    public static string $name = 'pending_approval';

    public function label(): string
    {
        return 'Pending Approval';
    }
}
