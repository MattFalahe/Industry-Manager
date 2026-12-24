<?php

namespace IndustryManager\Services;

/**
 * One reaction cycle at the user's facility: inputs after its material
 * bonus, the cycle time after its time bonus and skills, and with prices
 * what the cycle costs and earns. Inputs are bought, never reacted from
 * their own inputs here; the calculator plans whole chains.
 *
 * Quantities are what a cycle takes on average over many runs. A job
 * rounds its total up once, so a short job pays slightly more.
 *
 * Alchemy's unrefined output sells on almost no market, so when it comes
 * with reprocessing data it is valued as what it refines into, at the
 * user's yield.
 */
class ReactionMatrix
{
    /**
     * @param  float  $material  the facility's material multiplier
     * @param  float  $time  the facility's and the skills' time multiplier
     * @param  callable(int):?float  $buy  what one input costs, fees included
     * @param  ?float  $sell  what one unit of output sells for, before taxes
     * @param  ?float  $keep  the share of a sale left after taxes
     * @param  ?array  $refine  what one unit of output refines into, as ReactionService::reprocessing gives it
     * @param  float  $yield  the share of that the user's reprocessing keeps, 0 to 1
     * @param  ?callable(int):?float  $sellRefined  what one unit of a refined material sells for
     */
    public static function cycle(array $recipe, float $material, float $time, callable $buy, ?float $sell, ?float $keep, ?array $refine = null, float $yield = 0.0, ?callable $sellRefined = null): array
    {
        $inputs = [];
        $cost = 0.0;
        $unpriced = 0;
        foreach ($recipe['materials'] as $m) {
            $quantity = max(1.0, (int) $m['base_quantity'] * $material);
            $price = $buy((int) $m['type_id']);
            $inputs[] = [
                'type_id' => (int) $m['type_id'],
                'name' => $m['name'],
                'quantity' => $quantity,
                'price' => $price,
                'value' => $price === null ? null : $quantity * $price,
            ];
            if ($price === null) {
                $unpriced++;
            } else {
                $cost += $quantity * $price;
            }
        }

        $seconds = (int) ($recipe['time'] ?? 0) * $time;
        $output = max(1, (int) ($recipe['product_quantity'] ?? 1));
        $refined = [];
        if ($refine && $sellRefined !== null) {
            $sell = 0.0;
            foreach ($refine as $r) {
                $price = $sellRefined($r['type_id']);
                $refined[] = $r + ['per_cycle' => $output * $r['quantity'] * $yield, 'price' => $price];
                $sell = $sell === null || $price === null ? null : $sell + $r['quantity'] * $yield * $price;
            }
        }
        $value = $sell !== null && $keep !== null ? $output * $sell * $keep : null;
        $inputCost = $unpriced === 0 ? $cost : null;
        $profit = $value !== null && $inputCost !== null ? $value - $inputCost : null;

        return [
            'inputs' => $inputs,
            'input_cost' => $inputCost,
            'output_quantity' => $output,
            'output_value' => $value,
            'refined' => $refined,
            'seconds' => $seconds,
            'profit' => $profit,
            'per_day' => $profit !== null && $seconds > 0 ? $profit * 86400 / $seconds : null,
            'margin' => $profit !== null && $inputCost > 0 ? $profit / $inputCost * 100 : null,
            'unpriced' => $unpriced,
        ];
    }
}
