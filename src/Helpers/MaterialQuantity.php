<?php

namespace IndustryManager\Helpers;

/**
 * The game's material formula for one input of one job:
 * max(runs, ceil(round(base * runs * (1 - ME) * facility, 2))).
 * Every run takes at least one unit, and the rounding to two places before
 * rounding up is what keeps it level with the industry window.
 */
class MaterialQuantity
{
    public static function of(int $baseQuantity, int $runs, float $meFraction, float $facilityMultiplier = 1.0): int
    {
        $runs = max(1, $runs);
        $adjusted = $baseQuantity * $runs * (1.0 - $meFraction) * $facilityMultiplier;

        return (int) max($runs, (int) ceil(round($adjusted, 2)));
    }
}
