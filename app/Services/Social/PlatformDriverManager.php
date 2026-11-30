<?php

namespace App\Services\Social;

use App\Contracts\SocialPlatformDriver;
use App\Enums\SocialPlatform;
use App\Services\Social\Drivers\FacebookDriver;
use App\Services\Social\Drivers\InstagramDriver;
use App\Services\Social\Drivers\LinkedInDriver;
use App\Services\Social\Drivers\ThreadsDriver;
use App\Services\Social\Drivers\XDriver;
use InvalidArgumentException;

class PlatformDriverManager
{
    /**
     * @param  array<string, SocialPlatformDriver>  $drivers
     */
    public function __construct(
        private array $drivers = [],
    ) {}

    public function driver(SocialPlatform|string $platform): SocialPlatformDriver
    {
        $resolved = $platform instanceof SocialPlatform
            ? $platform
            : SocialPlatform::from($platform);

        if (isset($this->drivers[$resolved->value])) {
            return $this->drivers[$resolved->value];
        }

        $driver = match ($resolved) {
            SocialPlatform::Threads => app(ThreadsDriver::class),
            SocialPlatform::X => app(XDriver::class),
            SocialPlatform::LinkedIn => app(LinkedInDriver::class),
            SocialPlatform::Instagram => app(InstagramDriver::class),
            SocialPlatform::Facebook => app(FacebookDriver::class),
        };

        return $this->drivers[$resolved->value] = $driver;
    }

    public function extend(SocialPlatform $platform, SocialPlatformDriver $driver): void
    {
        $this->drivers[$platform->value] = $driver;
    }

    /**
     * @return array<int, SocialPlatform>
     */
    public function supported(): array
    {
        return SocialPlatform::cases();
    }

    public function ensureSupported(string $platform): SocialPlatform
    {
        return SocialPlatform::tryFrom($platform)
            ?? throw new InvalidArgumentException("Unsupported social platform [{$platform}].");
    }
}
