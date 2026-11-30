<?php

namespace App\States\SocialPost;

class Failed extends SocialPostState
{
    public static string $name = 'failed';

    public function label(): string
    {
        return 'Failed';
    }
}
