<?php

namespace App\States\SocialPost;

class Scheduled extends SocialPostState
{
    public static string $name = 'scheduled';

    public function label(): string
    {
        return 'Scheduled';
    }
}
