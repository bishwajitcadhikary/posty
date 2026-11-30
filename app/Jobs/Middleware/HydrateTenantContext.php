<?php

namespace App\Jobs\Middleware;

use App\Support\TenantContext;
use Closure;

class HydrateTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        $userId = property_exists($job, 'userId') && is_int($job->userId)
            ? $job->userId
            : null;

        if ($userId === null) {
            return $next($job);
        }

        return TenantContext::runAs($userId, fn (): mixed => $next($job));
    }
}
