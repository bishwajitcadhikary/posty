<?php

namespace App\States\CommentDraft;

class Failed extends CommentDraftState
{
    public static string $name = 'failed';

    public function label(): string
    {
        return 'Failed';
    }
}
