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
 *   - A page that needs many recipes loads them together (load), a few queries
 *     for all of them, and each recipe is read once per request.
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

    /** Recipes read per round trip, so a query and a cache reply stay a sane size. */
    private const LOAD_CHUNK = 500;

    private const DEFAULT_MAX_DEPTH = 5;

    /** Per-request memo of the buildable map, keyed by activityId. */
    private static array $buildableMapMemo = [];

    /** @var array<int,array<int,?array>>  activity => blueprint => recipe, null where there is none */
    private array $recipes = [];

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

        $this->load([$blueprintTypeId], $activityId);

        return $this->recipes[$activityId][$blueprintTypeId];
    }

    /**
     * Reads these recipes into the request, from the cache where they are
     * and from the tables together where they aren't.
     *
     * @param  int[]  $blueprintTypeIds
     */
    public function load(array $blueprintTypeIds, int $activityId = IndustryActivity::MANUFACTURING): void
    {
        $have = $this->recipes[$activityId] ?? [];
        $todo = array_keys(array_filter(array_flip($blueprintTypeIds), fn ($bp) => ! array_key_exists($bp, $have), ARRAY_FILTER_USE_KEY));
        if ($todo === [] || ! IndustryData::isInstalled()) {
            return;
        }

        $prefix = 'im:recipe:v3:' . $this->sdeVersion() . ':' . $activityId . ':';
        foreach (array_chunk($todo, self::LOAD_CHUNK) as $chunk) {
            $cached = Cache::many(array_map(fn ($bp) => $prefix . $bp, $chunk));
            $missing = [];
            foreach ($chunk as $bp) {
                $recipe = $cached[$prefix . $bp] ?? null;
                $this->recipes[$activityId][$bp] = is_array($recipe) ? $recipe : null;
                if (! is_array($recipe)) {
                    $missing[] = $bp;
                }
            }
            if ($missing === []) {
                continue;
            }

            $store = [];
            foreach ($this->buildRecipes($missing, $activityId) as $bp => $recipe) {
                $this->recipes[$activityId][$bp] = $recipe;
                $store[$prefix . $bp] = $recipe;
            }
            if ($store !== []) {
                Cache::putMany($store, self::RECIPE_TTL);
            }
        }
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

    /**
     * @param  int[]  $bps
     * @return array<int,array>  blueprint => recipe, without the ones that have none
     */
    private function buildRecipes(array $bps, int $activityId): array
    {
        $of = fn (string $table) => DB::table($table . ' as r')
            ->whereIn('r.blueprint_type_id', $bps)
            ->where('r.activity_id', $activityId);

        $products = $of(IndustryData::TABLE_PRODUCTS)
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'r.product_type_id')
            ->get(['r.blueprint_type_id', 'r.product_type_id', 'r.quantity', 't.group_id', 't.category_id'])
            ->groupBy('blueprint_type_id');

        $materials = $of(IndustryData::TABLE_MATERIALS)
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'r.material_type_id')
            ->get(['r.blueprint_type_id', 'r.material_type_id', 'r.quantity', 't.name', 't.group_id', 't.category_id'])
            ->groupBy('blueprint_type_id');

        $skills = $of(IndustryData::TABLE_SKILLS)
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'r.skill_type_id')
            ->get(['r.blueprint_type_id', 'r.skill_type_id', 'r.level', 't.name'])
            ->groupBy('blueprint_type_id');

        $times = $of(IndustryData::TABLE_ACTIVITIES)->pluck('r.time', 'r.blueprint_type_id');
        $names = DB::table(IndustryData::TABLE_TYPES)->whereIn('type_id', $bps)->pluck('name', 'type_id');
        $buildable = $this->buildableMap(IndustryActivity::MANUFACTURING);

        $recipes = [];
        foreach ($bps as $bp) {
            $product = isset($products[$bp]) ? $products[$bp]->first() : null;
            if ($product === null && ! isset($materials[$bp])) {
                continue;
            }

            $recipes[$bp] = [
                'blueprint_type_id' => $bp,
                'blueprint_name' => $names[$bp] ?? ('Blueprint #' . $bp),
                'activity_id' => $activityId,
                'product_type_id' => isset($product->product_type_id) ? (int) $product->product_type_id : null,
                'product_quantity' => (int) ($product->quantity ?? 1),
                // Rig bonuses go by what a job makes, so the planner needs these.
                'product_group_id' => isset($product->group_id) ? (int) $product->group_id : null,
                'product_category_id' => isset($product->category_id) ? (int) $product->category_id : null,
                'time' => (int) ($times[$bp] ?? 0),
                'materials' => ($materials[$bp] ?? collect())->map(function ($m) use ($buildable) {
                    $mid = (int) $m->material_type_id;

                    return [
                        'type_id' => $mid,
                        'name' => $m->name ?? ('Type #' . $mid),
                        'group_id' => $m->group_id !== null ? (int) $m->group_id : null,
                        'category_id' => $m->category_id !== null ? (int) $m->category_id : null,
                        'base_quantity' => (int) $m->quantity,
                        'buildable_blueprint' => $buildable[$mid] ?? null,
                    ];
                })->values()->all(),
                'skills' => ($skills[$bp] ?? collect())->map(fn ($r) => [
                    'skill_id' => (int) $r->skill_type_id,
                    'name' => $r->name ?? ('Skill #' . $r->skill_type_id),
                    'level' => (int) $r->level,
                ])->values()->all(),
            ];
        }

        return $recipes;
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
