<?php

namespace App\Enums;

enum SocialPlatform: string
{
    case Threads = 'threads';
    case X = 'x';
    case LinkedIn = 'linkedin';
    case Instagram = 'instagram';
    case Facebook = 'facebook';

    public function label(): string
    {
        return match ($this) {
            self::Threads => 'Threads',
            self::X => 'X (Twitter)',
            self::LinkedIn => 'LinkedIn',
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
        };
    }

    public function socialiteDriver(): string
    {
        return match ($this) {
            self::LinkedIn => 'linkedin-openid',
            default => $this->value,
        };
    }
}
