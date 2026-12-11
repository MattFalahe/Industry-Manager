<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;

/**
 * ReactionService — browse list of reaction formulas (activity 11).
 *
 * The per-formula breakdown (inputs / output / time / skills) reuses
 * ProductionCalculator::recipe($formulaTypeId, IndustryActivity::REACTIONS),
 * so there's a single recipe code path. This service supplies the
 * searchable formula catalogue, cached per import, and what alchemy's
 * unrefined products reprocess into.
 */
class ReactionService
{
    private const TTL = 604800;

    /**
     * @return Collection<int,array>
     */
    public function formulas(): Collection
    {
        if (! IndustryData::isInstalled()) {
            return collect();
        }

        // v2: unpublished formulas left out. CCP ships at least one test
        // formula that duplicates a real one.
        $cached = Cache::remember('im:reaction_formulas:v2:' . IndustryData::recipeVersion(), self::TTL, function () {
            return DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
                ->join(IndustryData::TABLE_TYPES . ' as ft', 'ft.type_id', '=', 'p.blueprint_type_id')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as ot', 'ot.type_id', '=', 'p.product_type_id')
                ->where('p.activity_id', IndustryActivity::REACTIONS)
                ->where('ft.published', true)
                ->orderBy('ot.name')
                ->get([
                    'p.blueprint_type_id as formula_type_id',
                    'ft.name as formula_name',
                    'p.product_type_id as output_type_id',
                    'ot.name as output_name',
                    'p.quantity as output_qty',
                ])
                ->map(fn ($r) => [
                    'formula_type_id' => (int) $r->formula_type_id,
                    'formula_name' => $r->formula_name ?? ('Formula #' . $r->formula_type_id),
                    'output_type_id' => (int) $r->output_type_id,
                    'output_name' => $r->output_name ?? ('Type #' . $r->output_type_id),
                    'output_qty' => (int) $r->output_qty,
                ])
                ->all();
        });

        return collect($cached);
    }

    /**
     * What one unit of each type reprocesses into at a perfect yield, from
     * SeAT's own static data. Alchemy's unrefined products are worth only
     * what they refine into, so this is how they are valued. Types SeAT has
     * no reprocessing data for are left out.
     *
     * @param  int[]  $typeIds
     * @return array<int, array<int, array{type_id:int, name:string, quantity:float}>>
     */
    public function reprocessing(array $typeIds): array
    {
        $typeIds = array_values(array_unique(array_map('intval', $typeIds)));
        if ($typeIds === [] || ! Schema::hasTable('invTypeMaterials') || ! Schema::hasTable('invTypes')) {
            return [];
        }

        try {
            $rows = DB::table('invTypeMaterials as m')
                ->join('invTypes as t', 't.typeID', '=', 'm.typeID')
                ->leftJoin('invTypes as mt', 'mt.typeID', '=', 'm.materialTypeID')
                ->whereIn('m.typeID', $typeIds)
                ->orderByDesc('m.quantity')
                ->get(['m.typeID', 'm.materialTypeID', 'm.quantity', 't.portionSize', 'mt.typeName']);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Industry Manager] reprocessing data failed: ' . $e->getMessage());

            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->typeID][] = [
                'type_id' => (int) $r->materialTypeID,
                'name' => $r->typeName ?? ('Type #' . $r->materialTypeID),
                'quantity' => (int) $r->quantity / max(1, (int) $r->portionSize),
            ];
        }

        return $out;
    }
}
