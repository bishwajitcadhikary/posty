<?php

namespace App\States\SocialPost;

class Publishing extends SocialPostState
{
    public static string $name = 'publishing';

    public function label(): string
    {
        return 'Publishing';
    }
}
