<?php

namespace App\States\CommentDraft;

class Publishing extends CommentDraftState
{
    public static string $name = 'publishing';

    public function label(): string
    {
        return 'Publishing';
    }
}
