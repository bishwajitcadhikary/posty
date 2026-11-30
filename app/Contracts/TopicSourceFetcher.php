<?php

namespace App\Contracts;

use App\Data\DiscoveredTopicCandidate;
use App\Models\ContentSource;
use Illuminate\Support\Collection;

interface TopicSourceFetcher
{
    /**
     * @return Collection<int, DiscoveredTopicCandidate>
     */
    public function fetch(ContentSource $source): Collection;
}
