<?php

namespace App\States\CommentDraft;

class Expired extends CommentDraftState
{
    public static string $name = 'expired';

    public function label(): string
    {
        return 'Expired';
    }
}
