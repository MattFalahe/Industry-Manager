<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\HangarStock;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\OpenJobs;

/**
 * What the user already has toward a build: items in the hangars their
 * setup counts, and what running manufacturing and reaction jobs will
 * deliver. Both come from what SeAT last synced, so a hangar emptied in the
 * last hour can still show as full.
 */
class StockService
{

    private const PERSONAL_FLAGS = ['Hangar', 'Unlocked', 'Locked'];

    private const CORPORATION_FLAGS = ['Unlocked', 'Locked', 'CorpSAG1', 'CorpSAG2', 'CorpSAG3', 'CorpSAG4', 'CorpSAG5', 'CorpSAG6', 'CorpSAG7'];

    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    /**
     * @param  int[]  $typeIds
     * @return array<int,array{hangar:int,pending:int}>
     */
    public function forTypes(array $typeIds, array $setup, ?int $systemId = null): array
    {
        $typeIds = array_values(array_unique(array_filter(array_map('intval', $typeIds))));
        if ($typeIds === []) {
            return [];
        }

        $chars = ! empty($setup['count_personal']) ? $this->resolver->characterIds() : [];
        $divisions = $setup['corporation_divisions'] ?? [];
        $onlySystem = ! empty($setup['stock_in_system_only']) ? $systemId : null;

        $stock = [];
        foreach ($this->hangarRows($typeIds, $chars, $divisions, $onlySystem) as $type => $qty) {
            $stock[$type]['hangar'] = $qty;
        }
        foreach ($this->pendingOutput($typeIds, $chars, array_keys($divisions), $onlySystem) as $type => $qty) {
            $stock[$type]['pending'] = $qty;
        }

        foreach ($stock as $type => $row) {
            $stock[$type] = ['hangar' => (int) ($row['hangar'] ?? 0), 'pending' => (int) ($row['pending'] ?? 0)];
        }

        return $stock;
    }

    /**
     * Assembled ships and fitted-out modules are left out: a job only takes
     * packaged items, and SeAT marks an assembled one as a singleton.
     *
     * @return array<int,int>  type => quantity
     */
    private function hangarRows(array $typeIds, array $chars, array $divisions, ?int $onlySystem): array
    {
        $found = [];

        if ($chars !== []) {
            $rows = DB::table('character_assets')
                ->whereIn('character_id', $chars)
                ->whereIn('type_id', $typeIds)
                ->where('is_singleton', false)
                ->whereIn('location_flag', self::PERSONAL_FLAGS)
                ->groupBy('location_id', 'location_flag', 'type_id')
                ->selectRaw('location_id, location_flag, type_id, SUM(quantity) as quantity')
                ->get();
            $parents = $this->parents('character_assets', 'character_id', $chars, $rows);

            foreach ($rows as $r) {
                $at = HangarStock::locate((array) $r, $parents);
                if ($at !== null && $at['division'] === null) {
                    $found[] = [(int) $r->type_id, (int) $r->quantity, $at['location_id']];
                }
            }
        }

        if ($divisions !== []) {
            $rows = DB::table('corporation_assets')
                ->whereIn('corporation_id', array_keys($divisions))
                ->whereIn('type_id', $typeIds)
                ->where('is_singleton', false)
                ->whereIn('location_flag', self::CORPORATION_FLAGS)
                ->groupBy('corporation_id', 'location_id', 'location_flag', 'type_id')
                ->selectRaw('corporation_id, location_id, location_flag, type_id, SUM(quantity) as quantity')
                ->get();
            $parents = $this->parents('corporation_assets', 'corporation_id', array_keys($divisions), $rows);

            foreach ($rows as $r) {
                $at = HangarStock::locate((array) $r, $parents);
                if ($at !== null && in_array($at['division'], $divisions[(int) $r->corporation_id] ?? [], true)) {
                    $found[] = [(int) $r->type_id, (int) $r->quantity, $at['location_id']];
                }
            }
        }

        $systems = $onlySystem !== null ? $this->systemsOf(array_column($found, 2)) : [];

        $out = [];
        foreach ($found as [$type, $qty, $location]) {
            if ($onlySystem !== null && ($systems[$location] ?? null) !== $onlySystem) {
                continue;
            }
            $out[$type] = ($out[$type] ?? 0) + $qty;
        }

        return $out;
    }

    /**
     * The containers and offices the rows sit in, and what those sit in,
     * two levels being as deep as hangars go.
     *
     * @return array<int,array{location_id:int,location_flag:string}>
     */
    private function parents(string $table, string $owner, array $owners, $rows): array
    {
        $parents = [];
        $want = [];
        foreach ($rows as $r) {
            if ($r->location_flag !== 'Hangar') {
                $want[(int) $r->location_id] = true;
            }
        }

        for ($round = 0; $round < 2 && $want !== []; $round++) {
            $next = [];
            foreach (array_chunk(array_keys($want), 1000) as $ids) {
                $items = DB::table($table)
                    ->whereIn($owner, $owners)
                    ->whereIn('item_id', $ids)
                    ->get(['item_id', 'location_id', 'location_flag']);
                foreach ($items as $i) {
                    $parents[(int) $i->item_id] = ['location_id' => (int) $i->location_id, 'location_flag' => (string) $i->location_flag];
                    if (! in_array($i->location_flag, ['Hangar', 'OfficeFolder'], true) && ! isset($parents[(int) $i->location_id])) {
                        $next[(int) $i->location_id] = true;
                    }
                }
            }
            $want = $next;
        }

        return $parents;
    }

    /**
     * What open manufacturing and reaction jobs will deliver, counted once
     * even when the job shows on both the character and the corporation.
     *
     * @return array<int,int>  type => quantity
     */
    private function pendingOutput(array $typeIds, array $chars, array $corps, ?int $onlySystem): array
    {
        $columns = ['job_id', 'blueprint_type_id', 'activity_id', 'product_type_id', 'runs', 'facility_id'];
        $activities = [IndustryActivity::MANUFACTURING, IndustryActivity::REACTIONS, IndustryActivity::JOB_REACTIONS];
        $jobs = [];

        if ($chars !== []) {
            foreach (OpenJobs::only(DB::table('character_industry_jobs')->whereIn('character_id', $chars))
                ->whereIn('activity_id', $activities)->whereIn('product_type_id', $typeIds)->get($columns) as $j) {
                $jobs[(int) $j->job_id] = $j;
            }
        }
        if ($corps !== []) {
            foreach (OpenJobs::only(DB::table('corporation_industry_jobs')->whereIn('corporation_id', $corps))
                ->whereIn('activity_id', $activities)->whereIn('product_type_id', $typeIds)->get($columns) as $j) {
                $jobs[(int) $j->job_id] = $j;
            }
        }

        if ($jobs === []) {
            return [];
        }

        $perRun = [];
        if (IndustryData::isInstalled()) {
            foreach (DB::table(IndustryData::TABLE_PRODUCTS)
                ->whereIn('blueprint_type_id', array_values(array_unique(array_map(fn ($j) => (int) $j->blueprint_type_id, $jobs))))
                ->get(['blueprint_type_id', 'activity_id', 'quantity']) as $p) {
                $perRun[(int) $p->blueprint_type_id . ':' . (int) $p->activity_id] = max(1, (int) $p->quantity);
            }
        }

        $systems = $onlySystem !== null ? $this->systemsOf(array_map(fn ($j) => (int) $j->facility_id, $jobs)) : [];

        $out = [];
        foreach ($jobs as $j) {
            if ($onlySystem !== null && ($systems[(int) $j->facility_id] ?? null) !== $onlySystem) {
                continue;
            }
            $key = (int) $j->blueprint_type_id . ':' . IndustryActivity::recipeActivity((int) $j->activity_id);
            $qty = (int) $j->runs * ($perRun[$key] ?? 1);
            $out[(int) $j->product_type_id] = ($out[(int) $j->product_type_id] ?? 0) + $qty;
        }

        return $out;
    }

    /**
     * The solar system each station or structure stands in.
     *
     * @param  int[]  $locations
     * @return array<int,int>
     */
    private function systemsOf(array $locations): array
    {
        $locations = array_values(array_unique(array_filter($locations)));
        if ($locations === []) {
            return [];
        }

        $out = DB::table('staStations')->whereIn('stationID', $locations)->pluck('solarSystemID', 'stationID')->all();
        $out += DB::table('universe_structures')->whereIn('structure_id', $locations)->pluck('solar_system_id', 'structure_id')->all();

        return array_map('intval', $out);
    }
}
