<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\IndustryActivity;

/**
 * Ranks the blueprints a user can reach by what building from them earns:
 * a unit's materials at the blueprint's best ME, each part built or bought
 * the way the calculator would choose, against what the product sells for
 * after taxes.
 *
 * A product with only a few sell orders is left out of the ranking. One
 * overpriced order on an empty market otherwise reads as a huge margin.
 */
class OpportunityService
{
    private BuildTools $tools;

    public function __construct(BuildTools $tools)
    {
        $this->tools = $tools;
    }

    /**
     * Every type costing these blueprints can touch: their products, and the
     * materials of every part down the chain that could be built.
     *
     * @param  int[]  $blueprints
     * @return int[]
     */
    public function typesFor(array $blueprints): array
    {
        $types = [];
        $seen = [];
        $walk = function (int $bp, int $activity) use (&$walk, &$types, &$seen) {
            $key = $bp . ':' . $activity;
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;

            $recipe = $this->tools->recipe($bp, $activity);
            if (! $recipe) {
                return;
            }
            $types[(int) $recipe['product_type_id']] = true;
            foreach ($recipe['materials'] as $m) {
                $types[(int) $m['type_id']] = true;
                $how = $this->tools->how((int) $m['type_id']);
                if ($how !== null) {
                    $walk($how[0], $how[1]);
                }
            }
        };

        foreach ($blueprints as $bp) {
            $walk((int) $bp, IndustryActivity::MANUFACTURING);
        }

        return array_keys($types);
    }

    /**
     * @param  iterable<array>  $owned  BlueprintRepository::groupByType rows
     * @param  BuildCosting  $costing  priced at the user's market
     * @param  callable(int):?float  $sell  what one unit of a product sells for
     * @param  callable(int):?int  $orders  how many sell orders a product has
     * @param  ?float  $keep  the share of a sale left after taxes
     * @param  float  $skillTime  the skills' time multiplier for manufacturing
     * @param  int  $minimumOrders  fewer sell orders than this and a product isn't ranked
     * @return array{ranked: array[], thin: array[], unpriced: array[]}
     */
    public function rank(iterable $owned, BuildCosting $costing, callable $sell, callable $orders, ?float $keep, float $skillTime, int $minimumOrders): array
    {
        $ranked = [];
        $thin = [];
        $unpriced = [];

        foreach ($owned as $bp) {
            $recipe = $this->tools->recipe((int) $bp['type_id'], IndustryActivity::MANUFACTURING);
            if (! $recipe || empty($recipe['product_type_id'])) {
                continue;
            }

            $me = max(0, min(10, (int) $bp['best_me']));
            $te = max(0, min(20, (int) $bp['best_te']));
            $product = (int) $recipe['product_type_id'];
            $perRun = max(1, (int) ($recipe['product_quantity'] ?? 1));
            $bonus = $this->tools->bonus(IndustryActivity::MANUFACTURING, $recipe);
            $seconds = (int) ($recipe['time'] ?? 0) * (1 - $te / 100) * $bonus['time'] * $skillTime;

            $cost = $costing->perUnit($recipe, IndustryActivity::MANUFACTURING, $me);
            $price = $sell($product);
            $net = $price !== null && $keep !== null ? $price * $keep : null;
            $profit = $cost !== null && $net !== null ? $net - $cost : null;

            $row = [
                'blueprint_type_id' => (int) $bp['type_id'],
                'blueprint' => $bp['type_name'],
                'product_type_id' => $product,
                'me' => $me,
                'te' => $te,
                'bpo' => (int) ($bp['bpo_count'] ?? 0) > 0,
                'cost' => $cost,
                'price' => $price,
                'profit' => $profit,
                'roi' => $profit !== null && $cost > 0 ? $profit / $cost * 100 : null,
                'per_run' => $perRun,
                'seconds' => $seconds,
                'per_day' => $profit !== null && $seconds > 0 ? $profit * $perRun * 86400 / $seconds : null,
                'orders' => $orders($product),
            ];

            if ($profit === null) {
                $unpriced[] = $row;
            } elseif (($row['orders'] ?? 0) < $minimumOrders) {
                $thin[] = $row;
            } else {
                $ranked[] = $row;
            }
        }

        usort($ranked, fn ($a, $b) => $b['per_day'] <=> $a['per_day']);

        return ['ranked' => $ranked, 'thin' => $thin, 'unpriced' => $unpriced];
    }
}
