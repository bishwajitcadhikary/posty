<?php

namespace App\Support;

use Illuminate\Support\Facades\Context;

class TenantContext
{
    private const string CONTEXT_KEY = 'tenant_id';

    public static function id(): ?int
    {
        $value = Context::getHidden(self::CONTEXT_KEY);

        return is_int($value) ? $value : null;
    }

    public static function set(int $userId): void
    {
        Context::addHidden(self::CONTEXT_KEY, $userId);
    }

    public static function clear(): void
    {
        Context::forgetHidden([self::CONTEXT_KEY]);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function runAs(int $userId, callable $callback): mixed
    {
        $previous = self::id();
        self::set($userId);

        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                self::set($previous);
            } else {
                self::clear();
            }
        }
    }
}
