<?php

namespace IndustryManager\Services;

/**
 * What a planned build costs and earns. Everything the build uses is valued
 * at the market, whether it comes from a hangar or not, so the same build
 * shows the same profit whatever is in stock. What there is left to buy is
 * worked out apart, in cash().
 *
 * Whole runs often make more of a part than the build uses. That spare is
 * still worth something, so it comes off the cost.
 *
 * A material without a price can't be counted as free: it would make the
 * build look better the less is known about it. So while one is missing, or
 * the broker fee on the buy orders is, there is no profit and no break-even,
 * and the cost is only what is known of it.
 */
class CostLedger
{
    /**
     * @param  array  $plan  a BuildPlanner plan
     * @param  array<int,?float>  $materialPrice  what one of each bought material costs
     * @param  array<int,?float>  $partValue  what one of each built part is worth
     * @param  array{sales:float, broker:?float, buy_orders:bool, sell_order:bool}  $taxes  percentages, and
     *         whether materials are bought through buy orders and the product sold through a sell order,
     *         the two that pay a broker fee
     */
    public static function of(array $plan, array $materialPrice, array $partValue, ?float $productPrice, array $taxes): array
    {
        $materials = 0.0;
        $unpriced = [];
        foreach ($plan['materials'] as $m) {
            $price = $materialPrice[$m['type_id']] ?? null;
            if ($price === null) {
                $unpriced[] = $m['name'];

                continue;
            }
            $materials += $m['need'] * $price;
        }

        $broker = $taxes['broker'];
        $buyFee = ! $taxes['buy_orders'] ? 0.0 : ($broker === null ? null : $materials * $broker / 100);

        $spare = 0.0;
        $slotSeconds = 0.0;
        foreach ($plan['steps'] as $s) {
            foreach ($s['jobs'] as $runs) {
                $slotSeconds += $runs * $s['per_run_seconds'];
            }
            if (! $s['is_root'] && $s['surplus'] > 0) {
                $spare += $s['surplus'] * ($partValue[$s['type_id']] ?? 0.0);
            }
        }

        $cost = $materials + ($buyFee ?? 0.0) - $spare;
        $quantity = $plan['root']['runs'] * $plan['root']['per_run'];

        $gross = $productPrice !== null ? $quantity * $productPrice : null;
        $salesTax = $gross !== null ? $gross * $taxes['sales'] / 100 : null;
        $sellFee = ! $taxes['sell_order'] ? 0.0 : ($broker === null || $gross === null ? null : $gross * $broker / 100);
        $net = $gross !== null && $sellFee !== null ? $gross - $salesTax - $sellFee : null;
        $complete = $unpriced === [] && $buyFee !== null;
        $profit = $net !== null && $complete ? $net - $cost : null;

        $sellBroker = $taxes['sell_order'] ? $broker : 0.0;
        $keep = $sellBroker === null ? null : 1 - ($taxes['sales'] + $sellBroker) / 100;
        $days = $slotSeconds / 86400;

        return [
            'materials' => $materials,
            'buy_fee' => $buyFee,
            'spare' => $spare,
            'cost' => $cost,
            'unpriced' => $unpriced,
            'complete' => $complete,
            'quantity' => $quantity,
            'cost_per_unit' => $complete && $quantity > 0 ? $cost / $quantity : null,
            'gross' => $gross,
            'sales_tax' => $salesTax,
            'sell_fee' => $sellFee,
            'net' => $net,
            'profit' => $profit,
            'margin' => $profit !== null && $cost > 0 ? $profit / $cost * 100 : null,
            'break_even' => $complete && $quantity > 0 && $keep !== null && $keep > 0 ? $cost / $quantity / $keep : null,
            'slot_days' => $days,
            'profit_per_slot_day' => $profit !== null && $days > 0 ? $profit / $days : null,
        ];
    }

    /**
     * ISK still to spend: the materials the hangars and running jobs don't
     * cover, with the broker fee when they are bought through buy orders.
     *
     * @return array{isk:float, unpriced:int}
     */
    public static function cash(array $plan, array $materialPrice, array $taxes): array
    {
        $isk = 0.0;
        $unpriced = 0;
        foreach ($plan['materials'] as $m) {
            if ($m['missing'] <= 0) {
                continue;
            }
            $price = $materialPrice[$m['type_id']] ?? null;
            if ($price === null) {
                $unpriced++;

                continue;
            }
            $isk += $m['missing'] * $price;
        }

        if ($taxes['buy_orders'] && $taxes['broker'] !== null) {
            $isk *= 1 + $taxes['broker'] / 100;
        }

        return ['isk' => $isk, 'unpriced' => $unpriced];
    }
}
