<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class BrandVoiceProfileData extends Data
{
    /**
     * @param  array<int, string>  $preferred_phrases
     * @param  array<int, string>  $banned_cliches
     * @param  array<int, string>  $off_limit_topics
     * @param  array<int, string>  $manual_locked_rules
     */
    public function __construct(
        public ?string $tone_summary = null,
        public array $preferred_phrases = [],
        public ?string $sentence_rhythm = null,
        public array $banned_cliches = [],
        public array $off_limit_topics = [],
        public array $manual_locked_rules = [],
        public ?CarbonImmutable $last_analyzed_at = null,
    ) {}
}
