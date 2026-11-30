<?php

namespace App\States\CommentDraft;

class Rejected extends CommentDraftState
{
    public static string $name = 'rejected';

    public function label(): string
    {
        return 'Rejected';
    }
}
