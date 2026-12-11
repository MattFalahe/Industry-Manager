<?php

namespace IndustryManager\Helpers;

/**
 * How long each research level takes. CCP's static data gives a blueprint's
 * time for the first level; every later level takes its rank over 105 times
 * that, which is why level 10 is so much slower than level 9.
 */
class ResearchLevels
{
    public const RANKS = [105, 250, 595, 1414, 3360, 8000, 19000, 45255, 107700, 256000];

    public const MAX_LEVEL = 10;

    public static function multiplier(int $level): float
    {
        $level = max(1, min(self::MAX_LEVEL, $level));

        return self::RANKS[$level - 1] / 105;
    }

    /**
     * Each level from just above $from up to $to, with its own time and the
     * running total.
     *
     * @return array<int,array{level:int, seconds:int, cumulative:int}>
     */
    public static function span(int $baseSeconds, int $from, int $to, float $timeMultiplier = 1.0): array
    {
        $from = max(0, min(self::MAX_LEVEL, $from));
        $to = max(0, min(self::MAX_LEVEL, $to));

        $rows = [];
        $total = 0;
        for ($level = $from + 1; $level <= $to; $level++) {
            $seconds = (int) ceil($baseSeconds * self::multiplier($level) * $timeMultiplier);
            $total += $seconds;
            $rows[] = ['level' => $level, 'seconds' => $seconds, 'cumulative' => $total];
        }

        return $rows;
    }
}
