<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;

/**
 * InventionCalculator — reads the invention recipe (activity 8) for a T1
 * blueprint: datacores, base success probability, invented T2 BPC + its base
 * run count, required skills, and time.
 *
 * Decryptor + skill modifiers are applied in the view (client-side) so the
 * user can compare options without round-trips; this service supplies the base
 * numbers. Cached per import like the manufacturing recipes.
 */
class InventionCalculator
{
    private const TTL = 604800;

    public function invent(int $blueprintTypeId): ?array
    {
        if (! IndustryData::isInstalled()) {
            return null;
        }

        $cacheKey = 'im:invention:' . IndustryData::recipeVersion() . ':' . $blueprintTypeId;

        return Cache::remember($cacheKey, self::TTL, function () use ($blueprintTypeId) {
            return $this->build($blueprintTypeId);
        });
    }

    private function build(int $bp): ?array
    {
        $act = IndustryActivity::INVENTION;

        $datacores = DB::table(IndustryData::TABLE_MATERIALS . ' as m')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'm.material_type_id')
            ->where('m.blueprint_type_id', $bp)
            ->where('m.activity_id', $act)
            ->get(['m.material_type_id', 'm.quantity', 't.name'])
            ->map(fn ($r) => [
                'type_id' => (int) $r->material_type_id,
                'name' => $r->name ?? ('Type #' . $r->material_type_id),
                'quantity' => (int) $r->quantity,
            ])->all();

        // Each outcome carries its own base chance (0..1).
        $products = DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'p.product_type_id')
            ->where('p.blueprint_type_id', $bp)
            ->where('p.activity_id', $act)
            ->get(['p.product_type_id', 'p.quantity', 'p.probability', 't.name']);

        if (empty($datacores) && $products->isEmpty()) {
            return null;
        }

        $outcomes = $products->map(fn ($p) => [
            'product_type_id' => (int) $p->product_type_id,
            'product_name' => $p->name ?? ('Type #' . $p->product_type_id),
            'base_runs' => (int) $p->quantity,
            'base_probability' => (float) ($p->probability ?? 0),
        ])->all();

        $skills = DB::table(IndustryData::TABLE_SKILLS . ' as s')
            ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 's.skill_type_id')
            ->where('s.blueprint_type_id', $bp)
            ->where('s.activity_id', $act)
            ->get(['s.skill_type_id', 's.level', 't.name'])
            ->map(fn ($r) => [
                'skill_id' => (int) $r->skill_type_id,
                'name' => $r->name ?? ('Skill #' . $r->skill_type_id),
                'level' => (int) $r->level,
            ])->all();

        $time = DB::table(IndustryData::TABLE_ACTIVITIES)
            ->where('blueprint_type_id', $bp)
            ->where('activity_id', $act)
            ->value('time');

        $bpName = DB::table(IndustryData::TABLE_TYPES)->where('type_id', $bp)->value('name');

        return [
            't1_blueprint_type_id' => $bp,
            't1_blueprint_name' => $bpName ?? ('Blueprint #' . $bp),
            'time' => (int) ($time ?? 0),
            'datacores' => $datacores,
            'skills' => $skills,
            'outcomes' => $outcomes,
        ];
    }
}
