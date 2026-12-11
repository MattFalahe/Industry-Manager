<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;

/**
 * ProductionCalculator — the heart of the plugin.
 *
 * Turns a blueprint + ME + runs into a material requirement, and recursively
 * into a full production tree down to base materials.
 *
 * Performance design:
 *   - A blueprint's RECIPE (which materials, base quantities, time, product) is
 *     static data, independent of ME/runs. It is cached under the import that
 *     loaded it (IndustryData::recipeVersion), so the next import starts a
 *     fresh cache. ME/runs are applied cheaply at compute time.
 *   - The product->blueprint reverse map ("can this material be built?") is
 *     built once and cached as a single blob, plus memoised per request.
 *   - Recursion reuses cached recipes, so a deep tree is mostly array math.
 *
 * Correctness — EVE manufacturing material formula (per material):
 *     modifier  = (1 - ME/100) * structureModifier * rigModifier
 *     adjusted  = baseQuantity * runs * modifier
 *     required  = max(runs, ceil(round(adjusted, 2)))
 * The max(runs, …) floor enforces "at least 1 unit per run per material".
 * round-to-2 before ceil matches the in-game rounding.
 *
 * tree() is the recipe as it stands, branch by branch, with no facility and
 * no stock. The calculator's real numbers come from BuildPlanner, which
 * takes its recipes from here.
 */
class ProductionCalculator
{
    /** 7 days; the SDE-version cache key is the real invalidator. */
    private const RECIPE_TTL = 604800;

    private const DEFAULT_MAX_DEPTH = 5;

    /** Per-request memo of the buildable map, keyed by activityId. */
    private static array $buildableMapMemo = [];

    /**
     * Apply the EVE material formula to a single base quantity.
     */
    public function adjustedQuantity(
        int $baseQuantity,
        int $runs,
        float $meFraction,
        float $structureModifier = 1.0,
        float $rigModifier = 1.0
    ): int {
        $runs = max(1, $runs);
        $modifier = (1.0 - $meFraction) * $structureModifier * $rigModifier;
        $adjusted = $baseQuantity * $runs * $modifier;

        return (int) max($runs, (int) ceil(round($adjusted, 2)));
    }

    /**
     * Product type => blueprint type for an activity (default manufacturing).
     * Lets the tree decide whether a material is itself buildable.
     *
     * @return array<int,int>
     */
    public function buildableMap(int $activityId = IndustryActivity::MANUFACTURING): array
    {
        if (isset(self::$buildableMapMemo[$activityId])) {
            return self::$buildableMapMemo[$activityId];
        }

        if (! IndustryData::isInstalled()) {
            return self::$buildableMapMemo[$activityId] = [];
        }

        // v2: the map now prefers published blueprints. Recipes carry the
        // pick as buildable_blueprint, so their key moved with it.
        $cacheKey = 'im:buildable_map:v2:' . $this->sdeVersion() . ':' . $activityId;

        $map = Cache::remember($cacheKey, self::RECIPE_TTL, function () use ($activityId) {
            $rows = DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'p.blueprint_type_id')
                ->where('p.activity_id', $activityId)
                ->get(['p.product_type_id', 'p.blueprint_type_id', 't.published'])
                ->map(fn ($r) => [(int) $r->product_type_id, (int) $r->blueprint_type_id, (bool) $r->published])
                ->all();

            return self::pickBlueprints($rows);
        });

        return self::$buildableMapMemo[$activityId] = $map;
    }

    /**
     * One blueprint per product. A few products have a second, unpublished
     * blueprint that CCP keeps for testing; a tree must never send someone to
     * build from one of those. Ties go to the lowest id so the pick doesn't
     * depend on row order.
     *
     * @param  array<int,array{0:int,1:int,2:bool}>  $rows  [product, blueprint, published]
     * @return array<int,int>  product => blueprint
     */
    public static function pickBlueprints(array $rows): array
    {
        $map = [];
        $published = [];

        foreach ($rows as [$product, $blueprint, $isPublished]) {
            if (! isset($map[$product])
                || ($isPublished && ! $published[$product])
                || ($isPublished === $published[$product] && $blueprint < $map[$product])) {
                $map[$product] = $blueprint;
                $published[$product] = $isPublished;
            }
        }

        return $map;
    }

    /**
     * The full static recipe for a blueprint+activity, cached.
     *
     * @return array|null  null when SDE absent or no such recipe
     */
    public function recipe(int $blueprintTypeId, int $activityId = IndustryActivity::MANUFACTURING): ?array
    {
        if (! IndustryData::isInstalled()) {
            return null;
        }

        $cacheKey = 'im:recipe:v3:' . $this->sdeVersion() . ':' . $activityId . ':' . $blueprintTypeId;

        return Cache::remember($cacheKey, self::RECIPE_TTL, function () use ($blueprintTypeId, $activityId) {
            return $this->buildRecipe($blueprintTypeId, $activityId);
        });
    }

    /**
     * Build a recursive production tree with ME/runs applied, plus a rolled-up
     * base-material total across the whole tree.
     *
     * Options: me (0-10), runs, max_depth, sub_component_me, activity_id.
     *
     * @return array{root:array, base_materials:array, assumptions:array}|null
     */
    public function tree(int $blueprintTypeId, array $opts = []): ?array
    {
        if (! IndustryData::isInstalled()) {
            return null;
        }

        $me = (float) ($opts['me'] ?? 0);
        $runs = max(1, (int) ($opts['runs'] ?? 1));
        $maxDepth = (int) ($opts['max_depth'] ?? self::DEFAULT_MAX_DEPTH);
        $subMe = (float) ($opts['sub_component_me'] ?? 0);
        $activityId = (int) ($opts['activity_id'] ?? IndustryActivity::MANUFACTURING);

        if ($this->recipe($blueprintTypeId, $activityId) === null) {
            return null;
        }

        $baseTotals = [];
        $root = $this->expand($blueprintTypeId, $activityId, $runs, $me, $subMe, $maxDepth, 0, [], $baseTotals);

        $baseList = array_values($baseTotals);
        usort($baseList, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'root' => $root,
            'base_materials' => $baseList,
            'assumptions' => [
                'me' => $me,
                'runs' => $runs,
                'sub_component_me' => $subMe,
                'max_depth' => $maxDepth,
                'activity_id' => $activityId,
            ],
        ];
    }

    /**
     * Industry Trace — per-material step-by-step breakdown of the ME formula,
     * exposing every intermediate value so an operator can reconcile a single
     * line against the in-game industry window and pinpoint any divergence.
     *
     * @return array{recipe:array, rows:array, me:int, runs:int}|null
     */
    public function trace(int $blueprintTypeId, int $me, int $runs, int $activityId = IndustryActivity::MANUFACTURING, float $facilityModifier = 1.0): ?array
    {
        if (! IndustryData::isInstalled()) {
            return null;
        }

        $recipe = $this->recipe($blueprintTypeId, $activityId);
        if (! $recipe) {
            return null;
        }

        $runs = max(1, $runs);
        $meFraction = max(0, min(10, $me)) / 100.0;
        $rows = [];
        foreach ($recipe['materials'] as $mat) {
            $base = $mat['base_quantity'];
            $afterRuns = $base * $runs;
            $modifier = (1.0 - $meFraction) * $facilityModifier;
            $adjusted = $afterRuns * $modifier;
            $rounded = round($adjusted, 2);
            $final = (int) max($runs, (int) ceil($rounded));

            $rows[] = [
                'type_id' => $mat['type_id'],
                'name' => $mat['name'],
                'base_quantity' => $base,
                'after_runs' => $afterRuns,
                'modifier' => $modifier,
                'adjusted' => $adjusted,
                'rounded' => $rounded,
                'final' => $final,
            ];
        }

        return [
            'recipe' => $recipe,
            'rows' => $rows,
            'me' => (int) $me,
            'runs' => $runs,
            'facility_modifier' => $facilityModifier,
        ];
    }

    // ----------------------------------------------------------------------
    // Internals
    // ----------------------------------------------------------------------

    private function buildRecipe(int $bp, int $activityId): ?array
    {
        $product = DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'p.product_type_id')
            ->where('p.blueprint_type_id', $bp)
            ->where('p.activity_id', $activityId)
            ->first(['p.product_type_id', 'p.quantity', 't.group_id', 't.category_id']);

        $materials = DB::table(IndustryData::TABLE_MATERIALS . ' as m')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'm.material_type_id')
            ->where('m.blueprint_type_id', $bp)
            ->where('m.activity_id', $activityId)
            ->get(['m.material_type_id', 'm.quantity', 't.name', 't.group_id', 't.category_id']);

        if ($materials->isEmpty() && $product === null) {
            return null;
        }

        $time = DB::table(IndustryData::TABLE_ACTIVITIES)
            ->where('blueprint_type_id', $bp)
            ->where('activity_id', $activityId)
            ->value('time');

        $skills = DB::table(IndustryData::TABLE_SKILLS . ' as s')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 's.skill_type_id')
            ->where('s.blueprint_type_id', $bp)
            ->where('s.activity_id', $activityId)
            ->get(['s.skill_type_id', 's.level', 't.name'])
            ->map(fn ($r) => [
                'skill_id' => (int) $r->skill_type_id,
                'name' => $r->name ?? ('Skill #' . $r->skill_type_id),
                'level' => (int) $r->level,
            ])
            ->all();

        $blueprintName = DB::table(IndustryData::TABLE_TYPES)->where('type_id', $bp)->value('name');
        $buildable = $this->buildableMap(IndustryActivity::MANUFACTURING);

        return [
            'blueprint_type_id' => $bp,
            'blueprint_name' => $blueprintName ?? ('Blueprint #' . $bp),
            'activity_id' => $activityId,
            'product_type_id' => isset($product->product_type_id) ? (int) $product->product_type_id : null,
            'product_quantity' => (int) ($product->quantity ?? 1),
            // Rig bonuses go by what a job makes, so the planner needs these.
            'product_group_id' => isset($product->group_id) ? (int) $product->group_id : null,
            'product_category_id' => isset($product->category_id) ? (int) $product->category_id : null,
            'time' => (int) ($time ?? 0),
            'materials' => $materials->map(function ($m) use ($buildable) {
                $mid = (int) $m->material_type_id;

                return [
                    'type_id' => $mid,
                    'name' => $m->name ?? ('Type #' . $mid),
                    'group_id' => $m->group_id !== null ? (int) $m->group_id : null,
                    'category_id' => $m->category_id !== null ? (int) $m->category_id : null,
                    'base_quantity' => (int) $m->quantity,
                    'buildable_blueprint' => $buildable[$mid] ?? null,
                ];
            })->all(),
            'skills' => $skills,
        ];
    }

    /**
     * Recursive expansion. Buildable materials within depth/cycle limits get
     * their own child node; everything else accumulates into $baseTotals.
     */
    private function expand(
        int $bp,
        int $activityId,
        int $runs,
        float $me,
        float $subMe,
        int $maxDepth,
        int $depth,
        array $path,
        array &$baseTotals
    ): array {
        $recipe = $this->recipe($bp, $activityId);
        $meFraction = $me / 100.0;
        $isCycle = in_array($bp, $path, true);
        $childPath = array_merge($path, [$bp]);

        $node = [
            'blueprint_type_id' => $bp,
            'product_type_id' => $recipe['product_type_id'] ?? null,
            'name' => $recipe['blueprint_name'] ?? ('Blueprint #' . $bp),
            'runs' => $runs,
            'time' => $recipe['time'] ?? 0,
            'depth' => $depth,
            'materials' => [],
        ];

        foreach ($recipe['materials'] as $mat) {
            $qty = $this->adjustedQuantity($mat['base_quantity'], $runs, $meFraction);

            $entry = [
                'type_id' => $mat['type_id'],
                'name' => $mat['name'],
                'quantity' => $qty,
                'buildable' => $mat['buildable_blueprint'] !== null,
                'children' => null,
            ];

            $canExpand = $mat['buildable_blueprint'] !== null
                && ! $isCycle
                && $depth < $maxDepth;

            if ($canExpand) {
                $subRecipe = $this->recipe($mat['buildable_blueprint'], IndustryActivity::MANUFACTURING);
                $perRun = max(1, (int) ($subRecipe['product_quantity'] ?? 1));
                $subRuns = (int) ceil($qty / $perRun);

                $entry['sub_runs'] = $subRuns;
                $entry['children'] = $this->expand(
                    $mat['buildable_blueprint'],
                    IndustryActivity::MANUFACTURING,
                    $subRuns,
                    $subMe,            // deeper levels use the sub-component ME assumption
                    $subMe,
                    $maxDepth,
                    $depth + 1,
                    $childPath,
                    $baseTotals
                );
            } else {
                // Leaf — acquire as-is. Roll into the base-material total.
                if (! isset($baseTotals[$mat['type_id']])) {
                    $baseTotals[$mat['type_id']] = [
                        'type_id' => $mat['type_id'],
                        'name' => $mat['name'],
                        'quantity' => 0,
                    ];
                }
                $baseTotals[$mat['type_id']]['quantity'] += $qty;
            }

            $node['materials'][] = $entry;
        }

        return $node;
    }

    private function sdeVersion(): string
    {
        return IndustryData::recipeVersion();
    }
}
