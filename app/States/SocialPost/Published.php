<?php

namespace App\States\SocialPost;

class Published extends SocialPostState
{
    public static string $name = 'published';

    public function label(): string
    {
        return 'Published';
    }
}
