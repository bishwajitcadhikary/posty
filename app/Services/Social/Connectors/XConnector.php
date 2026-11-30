<?php

namespace App\Services\Social\Connectors;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class XConnector extends Connector
{
    use AcceptsJson;

    public ?int $tries = 3;

    public ?int $retryInterval = 1000;

    public ?bool $useExponentialBackoff = true;

    public ?bool $throwOnMaxTries = false;

    public function resolveBaseUrl(): string
    {
        return 'https://api.x.com/2';
    }
}
