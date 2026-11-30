<?php

namespace App\Services\Scheduling;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Analytics\EngagementOptimizer;
use App\States\SocialPost\Published;
use App\States\SocialPost\Scheduled;
use Carbon\CarbonImmutable;

class SmartScheduleCalculator
{
    public function __construct(
        private readonly ?EngagementOptimizer $optimizer = null,
    ) {}

    public function nextSlot(SocialAccount $account, ?CarbonImmutable $from = null): CarbonImmutable
    {
        $tz = $account->settings->timezone;
        $candidate = ($from ?? CarbonImmutable::now($tz))
            ->setTimezone($tz)
            ->addMinutes(15)
            ->startOfMinute();

        $existingTimes = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereIn('state', [Scheduled::$name, Published::$name])
            ->where(function ($query) use ($candidate): void {
                $query->where('scheduled_for', '>=', $candidate->subHours(4)->utc())
                    ->orWhere('published_at', '>=', $candidate->subHours(4)->utc());
            })
            ->get(['scheduled_for', 'published_at'])
            ->map(fn (SocialPost $p): ?CarbonImmutable => $p->scheduled_for ?? $p->published_at)
            ->filter()
            ->values();

        $recommendedHours = ($this->optimizer ?? app(EngagementOptimizer::class))->recommendedPostingHours($account);
        $topCount = $recommendedHours === [] ? 0 : max(1, min(3, (int) floor(count($recommendedHours) / 2)));
        $topHours = array_slice($recommendedHours, 0, $topCount);
        $firstAvailable = null;

        for ($i = 0; $i < 96; $i++) {
            if ($this->isInQuietHours($candidate, $account->settings->quiet_hours_start, $account->settings->quiet_hours_end)) {
                $candidate = $candidate->addMinutes(30);

                continue;
            }

            $tooClose = $existingTimes->contains(
                fn (CarbonImmutable $existing): bool => abs($existing->diffInMinutes($candidate->utc())) < 180,
            );

            if ($tooClose) {
                $candidate = $candidate->addMinutes(30);

                continue;
            }

            $firstAvailable ??= $candidate->utc();

            if ($topHours === [] || in_array($candidate->hour, $topHours, true)) {
                return $candidate->utc();
            }

            $candidate = $candidate->addMinutes(30);
        }

        return $firstAvailable ?? $candidate->utc();
    }

    public function isInQuietHours(CarbonImmutable $localTime, string $startHm, string $endHm): bool
    {
        $currentMinutes = ($localTime->hour * 60) + $localTime->minute;
        $startMinutes = $this->toMinutes($startHm);
        $endMinutes = $this->toMinutes($endHm);

        if ($startMinutes === $endMinutes) {
            return false;
        }

        if ($startMinutes < $endMinutes) {
            return $currentMinutes >= $startMinutes && $currentMinutes < $endMinutes;
        }

        // Midnight wrap-around (e.g., 22:00 to 07:00)
        return $currentMinutes >= $startMinutes || $currentMinutes < $endMinutes;
    }

    private function toMinutes(string $hm): int
    {
        [$h, $m] = array_pad(explode(':', $hm), 2, '0');

        return ((int) $h * 60) + (int) $m;
    }
}
