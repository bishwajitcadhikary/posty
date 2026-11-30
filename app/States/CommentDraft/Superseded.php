<?php

namespace App\States\CommentDraft;

class Superseded extends CommentDraftState
{
    public static string $name = 'superseded';

    public function label(): string
    {
        return 'Superseded';
    }
}
