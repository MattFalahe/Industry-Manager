<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\PiTier;
use IndustryManager\Helpers\TypeNames;

/**
 * PiSchematicService — resolves Planetary Industry factory schematics and
 * builds the recursive P4 -> P0 input tree.
 *
 * PI has no ME/efficiency: input quantities are fixed, so the tree is
 * deterministic. Recipes are cached per import like the manufacturing
 * recipes.
 */
class PiSchematicService
{
    private const TTL = 604800;

    private const MAX_DEPTH = 6;

    /**
     * Largest quantity a tree is built for. A billion of any P4 still keeps
     * every P0 total far inside a 64-bit int; an unbounded one overflows to
     * a float halfway down the tree.
     */
    public const MAX_QUANTITY = 1000000000;

    /** Per-request memo of the output->schematic map. */
    private static ?array $outputMapMemo = null;

    /**
     * Output type => schematic, for every schematic.
     *
     * @return array<int,int>
     */
    public function outputMap(): array
    {
        if (self::$outputMapMemo !== null) {
            return self::$outputMapMemo;
        }

        if (! IndustryData::isPiInstalled()) {
            return self::$outputMapMemo = [];
        }

        $cacheKey = 'im:pi:outmap:' . $this->sdeVersion();

        return self::$outputMapMemo = Cache::remember($cacheKey, self::TTL, function () {
            return DB::table(IndustryData::TABLE_PI_TYPES)
                ->where('is_input', false)
                ->pluck('schematic_id', 'type_id')
                ->map(fn ($v) => (int) $v)
                ->toArray();
        });
    }

    /**
     * Full schematic recipe (output + cycle + inputs), cached.
     */
    public function recipe(int $schematicId): ?array
    {
        if (! IndustryData::isPiInstalled()) {
            return null;
        }

        $cacheKey = 'im:pi:recipe:' . $this->sdeVersion() . ':' . $schematicId;

        return Cache::remember($cacheKey, self::TTL, function () use ($schematicId) {
            return $this->buildRecipe($schematicId);
        });
    }

    public function recipeForOutput(int $outputTypeId): ?array
    {
        $sid = $this->outputMap()[$outputTypeId] ?? null;

        return $sid ? $this->recipe($sid) : null;
    }

    /**
     * Recursive P-tier tree to produce $quantity units of $outputTypeId.
     * Returns the root node plus a rolled-up base (P0/leaf) material total.
     *
     * @return array{root:array, base_materials:array}|null
     */
    public function tree(int $outputTypeId, ?int $quantity = null): ?array
    {
        if (! IndustryData::isPiInstalled()) {
            return null;
        }

        $recipe = $this->recipeForOutput($outputTypeId);
        if (! $recipe) {
            return null;
        }

        $quantity = $quantity ?? ($recipe['output']['qty'] ?? 1);
        $base = [];
        $root = $this->expand($outputTypeId, min(self::MAX_QUANTITY, max(1, $quantity)), 0, [], $base);

        $baseList = array_values($base);
        usort($baseList, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return ['root' => $root, 'base_materials' => $baseList];
    }

    /**
     * Browse list: every schematic with its output name + tier, for a
     * searchable catalogue.
     *
     * @return Collection<int,array>
     */
    public function allSchematics(): Collection
    {
        if (! IndustryData::isPiInstalled()) {
            return collect();
        }

        $cached = Cache::remember('im:pi:all:' . $this->sdeVersion(), self::TTL, function () {
            return DB::table(IndustryData::TABLE_PI_TYPES . ' as m')
                ->join(IndustryData::TABLE_PI_SCHEMATICS . ' as s', 's.schematic_id', '=', 'm.schematic_id')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'm.type_id')
                ->where('m.is_input', false)
                ->orderBy('t.name')
                ->get([
                    'm.schematic_id', 'm.type_id as output_type_id', 'm.quantity as output_qty',
                    's.name as schematic_name', 's.cycle_time', 't.name as output_name', 't.market_group_id',
                ])
                ->map(fn ($r) => [
                    'schematic_id' => (int) $r->schematic_id,
                    'schematic_name' => $r->schematic_name,
                    'output_type_id' => (int) $r->output_type_id,
                    'output_name' => $r->output_name ?? ('Type #' . $r->output_type_id),
                    'output_qty' => (int) $r->output_qty,
                    'cycle_time' => (int) $r->cycle_time,
                    'tier' => PiTier::tierForMarketGroup($r->market_group_id !== null ? (int) $r->market_group_id : null),
                ])
                ->all();
        });

        return collect($cached);
    }

    // ----------------------------------------------------------------------

    private function buildRecipe(int $schematicId): ?array
    {
        $base = DB::table(IndustryData::TABLE_PI_SCHEMATICS)
            ->where('schematic_id', $schematicId)
            ->first(['name', 'cycle_time']);

        if (! $base) {
            return null;
        }

        $rows = DB::table(IndustryData::TABLE_PI_TYPES . ' as m')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'm.type_id')
            ->where('m.schematic_id', $schematicId)
            ->get(['m.type_id', 'm.quantity', 'm.is_input', 't.name', 't.market_group_id']);

        $output = null;
        $inputs = [];
        foreach ($rows as $r) {
            $entry = [
                'type_id' => (int) $r->type_id,
                'name' => $r->name ?? ('Type #' . $r->type_id),
                'qty' => (int) $r->quantity,
                'tier' => PiTier::tierForMarketGroup($r->market_group_id !== null ? (int) $r->market_group_id : null),
            ];
            if (! $r->is_input) {
                $output = $entry;
            } else {
                $inputs[] = $entry;
            }
        }

        return [
            'schematic_id' => $schematicId,
            'name' => $base->name,
            'cycle_time' => (int) $base->cycle_time,
            'output' => $output,
            'inputs' => $inputs,
        ];
    }

    /**
     * @param  array|null  $input  the parent recipe's input entry for this type.
     *         Nothing makes a P0, so its name and tier only exist there.
     */
    private function expand(int $typeId, int $quantity, int $depth, array $path, array &$base, ?array $input = null): array
    {
        $recipe = $this->recipeForOutput($typeId);
        $isCycle = in_array($typeId, $path, true);

        // Leaf: no schematic produces this (raw P0), or depth/cycle guard.
        if (! $recipe || $isCycle || $depth >= self::MAX_DEPTH) {
            $name = $recipe['output']['name'] ?? $input['name'] ?? $this->typeName($typeId);
            $tier = $recipe['output']['tier'] ?? $input['tier'] ?? null;
            if (! isset($base[$typeId])) {
                $base[$typeId] = ['type_id' => $typeId, 'name' => $name, 'tier' => $tier, 'quantity' => 0];
            }
            $base[$typeId]['quantity'] += $quantity;

            return [
                'type_id' => $typeId,
                'name' => $name,
                'tier' => $tier,
                'quantity' => $quantity,
                'leaf' => true,
                'children' => [],
            ];
        }

        $outQty = max(1, (int) ($recipe['output']['qty'] ?? 1));
        $cycles = (int) ceil($quantity / $outQty);
        $childPath = array_merge($path, [$typeId]);

        $children = [];
        foreach ($recipe['inputs'] as $in) {
            $needed = $cycles * $in['qty'];
            $children[] = $this->expand($in['type_id'], $needed, $depth + 1, $childPath, $base, $in);
        }

        return [
            'type_id' => $typeId,
            'name' => $recipe['output']['name'] ?? $input['name'] ?? $this->typeName($typeId),
            'tier' => $recipe['output']['tier'] ?? $input['tier'] ?? null,
            'quantity' => $quantity,
            'cycles' => $cycles,
            'cycle_time' => $recipe['cycle_time'],
            'leaf' => false,
            'children' => $children,
        ];
    }

    private function typeName(int $typeId): string
    {
        $n = TypeNames::nameOf($typeId);

        return $n ?: ('Type #' . $typeId);
    }

    private function sdeVersion(): string
    {
        return IndustryData::recipeVersion();
    }
}
