<?php

namespace IndustryManager\Helpers;

/**
 * Format — small presentation helpers shared across views.
 */
class Format
{
    /**
     * Human EVE-style duration from seconds, e.g. 93600 -> "1d 2h".
     * Shows seconds only for sub-minute durations.
     */
    public static function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0s';
        }

        $d = intdiv($seconds, 86400);
        $seconds %= 86400;
        $h = intdiv($seconds, 3600);
        $seconds %= 3600;
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        $parts = [];
        if ($d) {
            $parts[] = $d . 'd';
        }
        if ($h) {
            $parts[] = $h . 'h';
        }
        if ($m) {
            $parts[] = $m . 'm';
        }
        if ($s && ! $d && ! $h) {
            $parts[] = $s . 's';
        }

        return implode(' ', $parts) ?: '0s';
    }

    /** 3.8 -> "3.8", 20.0 -> "20". */
    public static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * ISK the way the game shortens it: 1.25B, 340.5M, 12.3K, and small
     * amounts to the cent.
     */
    public static function isk(float $value): string
    {
        $abs = abs($value);
        $sign = $value < 0 ? '-' : '';

        foreach ([[1e12, 'T'], [1e9, 'B'], [1e6, 'M'], [1e3, 'K']] as [$size, $unit]) {
            if ($abs >= $size) {
                return $sign . number_format($abs / $size, 2) . $unit;
            }
        }

        return $sign . number_format($abs, 2);
    }

    /**
     * One activity's savings as chips: material => "-2% material", time => "-20% time".
     *
     * @param  array{material:?float, time:?float, cost:?float}  $bonus
     * @return array<string,string>
     */
    public static function savings(array $bonus): array
    {
        $parts = [];
        foreach (['material', 'time', 'cost'] as $kind) {
            if (($bonus[$kind] ?? null) !== null) {
                $parts[$kind] = '-' . self::percent((float) $bonus[$kind]) . '% ' . $kind;
            }
        }

        return $parts;
    }
}
