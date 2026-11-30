<?php

namespace App\States\SocialPost;

class Approved extends SocialPostState
{
    public static string $name = 'approved';

    public function label(): string
    {
        return 'Approved';
    }
}
