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
 * These are the base numbers; InventionMatrix applies the decryptors and the
 * skills. Cached per import like the manufacturing recipes.
 */
class InventionCalculator
{
    private const TTL = 604800;

    /** Ancient relics, which T3 blueprints are invented from in place of a T1 copy. */
    private const RELIC_CATEGORY = 34;

    /**
     * Every invention there is, looked up from the blueprint it makes: what
     * can be invented into it, at which base chance and for how many runs,
     * and what an attempt from each of those takes.
     *
     * @return array{products: array<int,array[]>, sources: array<int,array{relic:bool, datacores:array[], skills:array[]}>}
     */
    public function byProduct(): array
    {
        if (! IndustryData::isInstalled()) {
            return ['products' => [], 'sources' => []];
        }

        return Cache::remember('im:invention_map:v1:' . IndustryData::recipeVersion(), self::TTL, function () {
            $map = ['products' => [], 'sources' => []];

            $products = DB::table(IndustryData::TABLE_PRODUCTS . ' as p')
                ->join(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 'p.blueprint_type_id')
                ->where('p.activity_id', IndustryActivity::INVENTION)
                ->where('t.published', true)
                ->get(['p.blueprint_type_id', 'p.product_type_id', 'p.quantity', 'p.probability', 't.category_id']);
            foreach ($products as $p) {
                $source = (int) $p->blueprint_type_id;
                $map['products'][(int) $p->product_type_id][] = [
                    'source' => $source,
                    'chance' => (float) ($p->probability ?? 0),
                    'runs' => (int) $p->quantity,
                ];
                $map['sources'][$source] ??= ['relic' => (int) $p->category_id === self::RELIC_CATEGORY, 'datacores' => [], 'skills' => []];
            }

            foreach (DB::table(IndustryData::TABLE_MATERIALS)->where('activity_id', IndustryActivity::INVENTION)
                ->get(['blueprint_type_id', 'material_type_id', 'quantity']) as $m) {
                if (isset($map['sources'][(int) $m->blueprint_type_id])) {
                    $map['sources'][(int) $m->blueprint_type_id]['datacores'][] = ['type_id' => (int) $m->material_type_id, 'quantity' => (int) $m->quantity];
                }
            }

            foreach (DB::table(IndustryData::TABLE_SKILLS . ' as s')
                ->leftJoin(IndustryData::TABLE_TYPES . ' as t', 't.type_id', '=', 's.skill_type_id')
                ->where('s.activity_id', IndustryActivity::INVENTION)
                ->get(['s.blueprint_type_id', 's.skill_type_id', 't.name']) as $k) {
                if (isset($map['sources'][(int) $k->blueprint_type_id])) {
                    $map['sources'][(int) $k->blueprint_type_id]['skills'][] = ['skill_id' => (int) $k->skill_type_id, 'name' => (string) $k->name];
                }
            }

            return $map;
        });
    }

    public function invent(int $blueprintTypeId): ?array
    {
        if (! IndustryData::isInstalled()) {
            return null;
        }

        $cacheKey = 'im:invention:v2:' . IndustryData::recipeVersion() . ':' . $blueprintTypeId;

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

        $type = DB::table(IndustryData::TABLE_TYPES)->where('type_id', $bp)->first(['name', 'category_id']);

        return [
            't1_blueprint_type_id' => $bp,
            't1_blueprint_name' => $type->name ?? ('Blueprint #' . $bp),
            'relic' => (int) ($type->category_id ?? 0) === self::RELIC_CATEGORY,
            'time' => (int) ($time ?? 0),
            'datacores' => $datacores,
            'skills' => $skills,
            'outcomes' => $outcomes,
        ];
    }
}
