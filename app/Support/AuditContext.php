<?php

namespace App\Support;

class AuditContext
{
    /** @var list<string|null> */
    private static array $reasons = [];

    /**
     * Execute a callback with a scoped audit reason attached to any Auditable mutations inside.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function run(?string $reason, callable $callback): mixed
    {
        self::$reasons[] = $reason;

        try {
            return $callback();
        } finally {
            array_pop(self::$reasons);
        }
    }

    public static function reason(): ?string
    {
        if (self::$reasons === []) {
            return null;
        }

        return self::$reasons[array_key_last(self::$reasons)];
    }
}
