<?php

namespace App\Policies;

use App\Models\TelegramConnection;
use App\Models\User;

class TelegramConnectionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TelegramConnection $telegramConnection): bool
    {
        return $telegramConnection->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, TelegramConnection $telegramConnection): bool
    {
        return $telegramConnection->user_id === $user->id;
    }

    public function delete(User $user, TelegramConnection $telegramConnection): bool
    {
        return $telegramConnection->user_id === $user->id;
    }
}
