<?php

namespace App\Policies;

use App\Models\ContentSource;
use App\Models\User;

class ContentSourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ContentSource $contentSource): bool
    {
        return $contentSource->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ContentSource $contentSource): bool
    {
        return $contentSource->user_id === $user->id;
    }

    public function delete(User $user, ContentSource $contentSource): bool
    {
        return $contentSource->user_id === $user->id;
    }
}
