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

    /**
     * Both rates for a user's setup at a market, and which of their trades
     * pay the broker fee: buying through buy orders, selling through a sell
     * order.
     *
     * @return array{sales:float, broker:?float, buy_orders:bool, sell_order:bool}
     */
    public static function rates(array $levels, array $setup, bool $structure): array
    {
        return [
            'sales' => self::salesTax($levels),
            'broker' => self::brokerFee($levels, $setup['broker_fee'] ?? null, $structure),
            'buy_orders' => ($setup['material_price'] ?? 'sell') !== 'sell',
            'sell_order' => ($setup['product_price'] ?? 'sell') !== 'buy',
        ];
    }

    /** Whether every fee these trades pay is known, so that a profit can be worked out at all. */
    public static function known(array $rates): bool
    {
        return $rates['broker'] !== null || (! $rates['sell_order'] && ! $rates['buy_orders']);
    }

    /** The share of a sale left after taxes, or null while a fee these trades pay is unknown. */
    public static function keep(array $rates): ?float
    {
        if (! self::known($rates)) {
            return null;
        }

        return 1 - ($rates['sales'] + ($rates['sell_order'] ? $rates['broker'] : 0.0)) / 100;
    }

    /**
     * What a bought item costs against its price: a buy order pays the
     * broker fee on top. An unknown fee adds nothing here, and keep() holds
     * the profit back.
     */
    public static function buying(array $rates): float
    {
        return $rates['buy_orders'] && $rates['broker'] !== null ? 1 + $rates['broker'] / 100 : 1.0;
    }

    private static function level(array $levels, int $skill): int
    {
        return max(0, min(5, (int) ($levels[$skill] ?? 0)));
    }
}
