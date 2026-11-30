<?php

namespace App\States\CommentDraft;

class Approved extends CommentDraftState
{
    public static string $name = 'approved';

    public function label(): string
    {
        return 'Approved';
    }
}
