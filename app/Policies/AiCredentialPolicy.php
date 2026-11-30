<?php

namespace App\Policies;

use App\Models\TenantAiCredential;
use App\Models\User;

class AiCredentialPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TenantAiCredential $credential): bool
    {
        return $credential->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, TenantAiCredential $credential): bool
    {
        return $credential->user_id === $user->id;
    }

    public function delete(User $user, TenantAiCredential $credential): bool
    {
        return $credential->user_id === $user->id;
    }
}
