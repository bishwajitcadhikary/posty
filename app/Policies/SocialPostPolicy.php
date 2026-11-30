<?php

namespace App\Policies;

use App\Models\SocialPost;
use App\Models\User;

class SocialPostPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SocialPost $socialPost): bool
    {
        return $socialPost->user_id === $user->id;
    }

    public function update(User $user, SocialPost $socialPost): bool
    {
        return $socialPost->user_id === $user->id;
    }

    public function delete(User $user, SocialPost $socialPost): bool
    {
        return $socialPost->user_id === $user->id;
    }
}
