<?php

namespace App\States\SocialPost;

class Drafted extends SocialPostState
{
    public static string $name = 'drafted';

    public function label(): string
    {
        return 'Drafted';
    }
}
