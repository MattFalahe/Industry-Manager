<?php

namespace IndustryManager\Services;

use IndustryManager\Helpers\IndustryActivity;

/**
 * Ranks the blueprints a user can reach by what building from them earns:
 * a unit's materials at the blueprint's own ME, each part built or bought
 * the way the calculator would choose, against what the product sells for
 * after taxes. A copy that comes from invention carries its share of that.
 *
 * Profit a day is what one job slot earns in a day from the blueprint, held
 * to what is really there: a copy's runs run out, and a market takes only so
 * much. Manager Core records what is listed, not what trades, so the amount
 * listed now is the most a day is taken to sell.
 *
 * A product with only a few sell orders is left out of the ranking. One
 * overpriced order on an empty market otherwise reads as a huge margin.
 */
class OpportunityService
{
    /** What holds a day's units down when it isn't the job slot. */
    public const LIMIT_COPY = 'copy';
    public const LIMIT_MARKET = 'market';

    /**
     * Where a copy came from, for a type the user has no original of:
     * copied from one the market sells, invented, or neither (a drop, a
     * loyalty store, a trade), when nothing here knows what it cost.
     */
    public const COPIED = 'copied';
    public const INVENTED = 'invented';
    public const COST_UNKNOWN = 'unknown';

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
        $wave = array_map(fn ($bp) => [(int) $bp, IndustryActivity::MANUFACTURING], array_values($blueprints));

        // One layer of the chain at a time, so each layer's recipes are read together.
        while ($wave !== []) {
            $this->tools->load($wave);
            $next = [];
            foreach ($wave as [$bp, $activity]) {
                $key = $bp . ':' . $activity;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $recipe = $this->tools->recipe($bp, $activity);
                if (! $recipe) {
                    continue;
                }
                $types[(int) $recipe['product_type_id']] = true;
                foreach ($recipe['materials'] as $m) {
                    $types[(int) $m['type_id']] = true;
                    $how = $this->tools->how((int) $m['type_id']);
                    if ($how !== null && ! isset($seen[$how[0] . ':' . $how[1]])) {
                        $next[] = $how;
                    }
                }
            }
            $wave = $next;
        }

        return array_keys($types);
    }

    /**
     * Copies whose invention the ranking counts: those of types the user has
     * no original to copy from.
     *
     * @param  iterable<array>  $owned  BlueprintRepository::groupByType rows
     * @return array<int,array{0:int,1:int,2:int}>  [blueprint, ME, TE]
     */
    public static function inventedCopies(iterable $owned): array
    {
        $out = [];
        foreach ($owned as $bp) {
            if ($bp['original'] === null) {
                foreach ($bp['copies'] as $c) {
                    $out[] = [(int) $bp['type_id'], $c['me'], $c['te']];
                }
            }
        }

        return $out;
    }

    /**
     * @param  iterable<array>  $owned  BlueprintRepository::groupByType rows
     * @param  array{costing:BuildCosting, sell:callable(int):?float, orders:callable(int):?int, listed:callable(int):?int,
     *               keep:?float, invention:InventionCosting, seeded:callable(int):bool, minimum_orders:int}  $with
     *         costing: priced at the user's market; sell: what one unit of a product sells for;
     *         orders: how many sell orders a product has; listed: how many units the side of the
     *         market it is sold to holds; keep: the share of a sale left after taxes; seeded: whether
     *         the market sells a blueprint's original; minimum_orders: fewer than this and a product
     *         isn't ranked
     * @return array{ranked: array[], thin: array[], unpriced: array[]}
     */
    public function rank(iterable $owned, array $with): array
    {
        $ranked = [];
        $thin = [];
        $unpriced = [];

        foreach ($owned as $bp) {
            $recipe = $this->tools->recipe((int) $bp['type_id'], IndustryActivity::MANUFACTURING);
            if (! $recipe || empty($recipe['product_type_id'])) {
                continue;
            }

            // The original never runs out; copies at one ME and TE share the
            // runs they have left. The type shows as whichever earns most.
            $choices = $bp['original'] !== null ? [$bp['original'] + ['runs' => null]] : [];
            $row = null;
            foreach (array_merge($choices, $bp['copies']) as $choice) {
                $candidate = $this->row($bp, $recipe, $choice, $with);
                if ($row === null || ($candidate['per_day'] ?? -INF) > ($row['per_day'] ?? -INF)) {
                    $row = $candidate;
                }
            }
            if ($row === null) {
                continue;
            }

            if ($row['profit'] === null) {
                $unpriced[] = $row;
            } elseif (($row['orders'] ?? 0) < $with['minimum_orders']) {
                $thin[] = $row;
            } else {
                $ranked[] = $row;
            }
        }

        usort($ranked, fn ($a, $b) => $b['per_day'] <=> $a['per_day']);

        return ['ranked' => $ranked, 'thin' => $thin, 'unpriced' => $unpriced];
    }

    /**
     * One type built from one of the blueprints owned of it.
     *
     * @param  array{me:int, te:int, runs:?int}  $choice  runs left, or null for an original
     */
    private function row(array $bp, array $recipe, array $choice, array $with): array
    {
        $blueprint = (int) $bp['type_id'];
        $me = max(0, min(10, (int) $choice['me']));
        $te = max(0, min(20, (int) $choice['te']));
        $product = (int) $recipe['product_type_id'];
        $perRun = max(1, (int) ($recipe['product_quantity'] ?? 1));
        $bonus = $this->tools->bonus(IndustryActivity::MANUFACTURING, $recipe);
        $seconds = (int) ($recipe['time'] ?? 0) * (1 - $te / 100) * $bonus['time']
            * $this->tools->skillTime(IndustryActivity::MANUFACTURING, $recipe);

        $origin = null;
        $invention = 0.0;
        if ($bp['original'] === null) {
            if ($with['invention']->makes($blueprint)) {
                $origin = self::INVENTED;
                $invention = $with['invention']->perUnit($blueprint, $me, $te, $perRun);
            } else {
                $origin = ($with['seeded'])($blueprint) ? self::COPIED : self::COST_UNKNOWN;
            }
        }

        $materials = $with['costing']->perUnit($recipe, IndustryActivity::MANUFACTURING, $me);
        $cost = $materials !== null && $invention !== null ? $materials + $invention : null;
        $price = ($with['sell'])($product);
        $net = $price !== null && $with['keep'] !== null ? $price * $with['keep'] : null;
        $profit = $cost !== null && $net !== null ? $net - $cost : null;

        $units = $seconds > 0 ? $perRun * 86400 / $seconds : null;
        $limit = null;
        $left = $choice['runs'] !== null ? $choice['runs'] * $perRun : null;
        if ($units !== null && $left !== null && $left < $units) {
            [$units, $limit] = [$left, self::LIMIT_COPY];
        }
        $listed = ($with['listed'])($product);
        if ($units !== null && $listed !== null && $listed < $units) {
            [$units, $limit] = [$listed, self::LIMIT_MARKET];
        }

        return [
            'blueprint_type_id' => $blueprint,
            'blueprint' => $bp['type_name'],
            'product_type_id' => $product,
            'me' => $me,
            'te' => $te,
            'bpo' => $choice['runs'] === null,
            'runs_left' => $choice['runs'],
            'origin' => $origin,
            'invention' => $origin === self::INVENTED ? $invention : null,
            'cost' => $cost,
            'price' => $price,
            'profit' => $profit,
            'roi' => $profit !== null && $cost > 0 ? $profit / $cost * 100 : null,
            'per_run' => $perRun,
            'seconds' => $seconds,
            'units_a_day' => $units,
            'limit' => $limit,
            'per_day' => $profit !== null && $units !== null ? $profit * $units : null,
            'orders' => ($with['orders'])($product),
            'listed' => $listed,
        ];
    }
}
