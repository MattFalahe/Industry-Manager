<?php

namespace IndustryManager\Helpers;

/**
 * High, low or null security, from a system's true security as SeAT stores it
 * (mapDenormalize.security). CCP rounds 0.45 up to a displayed 0.5, and
 * anything above 0.0 shows as at least 0.1, so those are the edges.
 */
class SecurityBand
{
    public const HIGH = 'high';
    public const LOW = 'low';
    public const NULL = 'null';

    public static function of(?float $security): ?string
    {
        if ($security === null) {
            return null;
        }
        if ($security >= 0.45) {
            return self::HIGH;
        }
        if ($security > 0.0) {
            return self::LOW;
        }

        return self::NULL;
    }

    public static function label(?string $band): string
    {
        return [
            self::HIGH => 'High-sec',
            self::LOW => 'Low-sec',
            self::NULL => 'Null / WH',
        ][$band] ?? 'Unknown';
    }
}
