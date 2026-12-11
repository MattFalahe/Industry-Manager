<?php

namespace IndustryManager\Helpers;

/**
 * Sales tax and broker fee, as percentages, from the selling character's
 * skills. These are CCP's rates: sales tax 7.5% less 11% of it per level of
 * Accounting, and an NPC broker fee of 3% less 0.3 points per level of
 * Broker Relations, never below 1%.
 *
 * Standings lower an NPC broker fee further and a structure's owner sets its
 * own, so a fee the user knows wins over the worked-out one. Broker Relations
 * does nothing in a structure, where a fee the user hasn't given is left
 * unknown rather than guessed.
 */
class MarketTax
{
    public const ACCOUNTING = 16622;
    public const BROKER_RELATIONS = 3446;

    public const SALES_TAX = 7.5;
    public const SALES_TAX_CUT_PER_LEVEL = 0.11;

    public const BROKER_FEE = 3.0;
    public const BROKER_FEE_CUT_PER_LEVEL = 0.3;
    public const BROKER_FEE_FLOOR = 1.0;

    public static function salesTax(array $levels): float
    {
        return self::SALES_TAX * (1 - self::SALES_TAX_CUT_PER_LEVEL * self::level($levels, self::ACCOUNTING));
    }

    /**
     * @param  bool  $structure  the market is a player structure, where only the owner's fee counts
     */
    public static function brokerFee(array $levels, ?float $known, bool $structure): ?float
    {
        if ($known !== null) {
            return max(0.0, $known);
        }
        if ($structure) {
            return null;
        }

        return max(self::BROKER_FEE_FLOOR, self::BROKER_FEE - self::BROKER_FEE_CUT_PER_LEVEL * self::level($levels, self::BROKER_RELATIONS));
    }

    private static function level(array $levels, int $skill): int
    {
        return max(0, min(5, (int) ($levels[$skill] ?? 0)));
    }
}
