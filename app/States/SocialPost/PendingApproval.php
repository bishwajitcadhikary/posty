<?php

namespace App\States\SocialPost;

class PendingApproval extends SocialPostState
{
    public static string $name = 'pending_approval';

    public function label(): string
    {
        return 'Pending Approval';
    }
}
