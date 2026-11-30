<?php

namespace App\Services\Social\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;
use Saloon\Traits\Body\HasJsonBody;

class PlatformRequest extends Request
{
    /**
     * @param  array<string, mixed>  $queryParams
     * @param  array<string, mixed>  $headerParams
     */
    public function __construct(
        protected Method $method,
        private readonly string $endpoint,
        private readonly array $queryParams = [],
        private readonly array $headerParams = [],
    ) {}

    public function resolveEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultQuery(): array
    {
        return $this->queryParams;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultHeaders(): array
    {
        return $this->headerParams;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $queryParams
     */
    public static function json(Method $method, string $endpoint, array $payload = [], array $queryParams = []): Request
    {
        return new class($method, $endpoint, $payload, $queryParams) extends Request implements HasBody
        {
            use HasJsonBody;

            /**
             * @param  array<string, mixed>  $payload
             * @param  array<string, mixed>  $queryParams
             */
            public function __construct(
                protected Method $method,
                private readonly string $endpoint,
                private readonly array $payload,
                private readonly array $queryParams,
            ) {}

            public function resolveEndpoint(): string
            {
                return $this->endpoint;
            }

            /**
             * @return array<string, mixed>
             */
            protected function defaultBody(): array
            {
                return $this->payload;
            }

            /**
             * @return array<string, mixed>
             */
            protected function defaultQuery(): array
            {
                return $this->queryParams;
            }
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $headerParams
     */
    public static function form(Method $method, string $endpoint, array $payload = [], array $headerParams = []): Request
    {
        return new class($method, $endpoint, $payload, $headerParams) extends Request implements HasBody
        {
            use HasFormBody;

            /**
             * @param  array<string, mixed>  $payload
             * @param  array<string, mixed>  $headerParams
             */
            public function __construct(
                protected Method $method,
                private readonly string $endpoint,
                private readonly array $payload,
                private readonly array $headerParams,
            ) {}

            public function resolveEndpoint(): string
            {
                return $this->endpoint;
            }

            /**
             * @return array<string, mixed>
             */
            protected function defaultBody(): array
            {
                return $this->payload;
            }

            /**
             * @return array<string, mixed>
             */
            protected function defaultHeaders(): array
            {
                return $this->headerParams;
            }
        };
    }
}
