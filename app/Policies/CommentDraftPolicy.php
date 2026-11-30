<?php

namespace App\Policies;

use App\Models\CommentDraft;
use App\Models\User;

class CommentDraftPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CommentDraft $commentDraft): bool
    {
        return $commentDraft->user_id === $user->id;
    }

    public function update(User $user, CommentDraft $commentDraft): bool
    {
        return $commentDraft->user_id === $user->id;
    }
}
