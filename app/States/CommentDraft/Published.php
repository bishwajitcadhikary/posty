<?php

namespace App\States\CommentDraft;

class Published extends CommentDraftState
{
    public static string $name = 'published';

    public function label(): string
    {
        return 'Published';
    }
}
