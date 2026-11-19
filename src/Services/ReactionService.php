<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;

/**
 * ReactionService — browse list of reaction formulas (activity 11).
 *
 * The per-formula breakdown (inputs / output / time / skills) reuses
 * ProductionCalculator::recipe($formulaTypeId, IndustryActivity::REACTIONS),
 * so there's a single recipe code path. This service only supplies the
 * searchable formula catalogue, cached per import.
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

        $cached = Cache::remember('im:reaction_formulas:' . IndustryData::recipeVersion(), self::TTL, function () {
            return DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as ft', 'ft.type_id', '=', 'p.blueprint_type_id')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as ot', 'ot.type_id', '=', 'p.product_type_id')
                ->where('p.activity_id', IndustryActivity::REACTIONS)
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
}
