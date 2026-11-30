<?php

namespace App\States\SocialPost;

class Expired extends SocialPostState
{
    public static string $name = 'expired';

    public function label(): string
    {
        return 'Expired';
    }
}
