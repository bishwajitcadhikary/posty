<?php

namespace App\Policies;

use App\Models\SocialAccount;
use App\Models\User;

class SocialAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SocialAccount $socialAccount): bool
    {
        return $socialAccount->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SocialAccount $socialAccount): bool
    {
        return $socialAccount->user_id === $user->id;
    }

    public function delete(User $user, SocialAccount $socialAccount): bool
    {
        return $socialAccount->user_id === $user->id;
    }
}
