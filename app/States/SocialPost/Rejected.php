<?php

namespace App\States\SocialPost;

class Rejected extends SocialPostState
{
    public static string $name = 'rejected';

    public function label(): string
    {
        return 'Rejected';
    }
}
