<?php

namespace App\Services\Social\Connectors;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class LinkedInConnector extends Connector
{
    use AcceptsJson;

    public ?int $tries = 3;

    public ?int $retryInterval = 1000;

    public ?bool $useExponentialBackoff = true;

    public ?bool $throwOnMaxTries = false;

    public function resolveBaseUrl(): string
    {
        return 'https://api.linkedin.com/rest';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return [
            'X-Restli-Protocol-Version' => '2.0.0',
            'LinkedIn-Version' => '202501',
        ];
    }
}
