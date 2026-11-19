<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\SecurityBand;
use IndustryManager\Helpers\StructureBonus;
use IndustryManager\Helpers\StructureTypes;
use IndustryManager\Helpers\TypeNames;

/**
 * StructureService — the user's corporation industry structures (Engineering
 * Complexes, Refineries and the faction Fortizars) with their fitted rigs and
 * what each is worth where it stands.
 *
 * Rigs are read with ONE targeted query against corporation_assets filtered to
 * RigSlot location_flags — NOT by eager-loading every asset at each structure
 * (which would pull fuel, ammo, etc.). This mirrors what SeAT's own structure
 * detail view surfaces via CorporationStructure->rig_slots, but stays cheap.
 *
 * Bonuses come from the imported structure bonuses, so a rig's numbers follow
 * CCP's data, its own security scaling included.
 */
class StructureService
{
    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    /**
     * @return Collection<int,array>
     */
    public function forUser(): Collection
    {
        $corpIds = $this->resolver->ownCorporationIds();
        if (empty($corpIds)) {
            return collect();
        }

        $structures = TypeNames::join(DB::table('corporation_structures as s'), 's.type_id', 't')
            ->leftJoin('universe_structures as u', 'u.structure_id', '=', 's.structure_id')
            ->leftJoin('mapDenormalize as m', 'm.itemID', '=', 's.system_id')
            ->whereIn('s.corporation_id', $corpIds)
            ->whereIn('s.type_id', $this->industryStructureTypes())
            ->get([
                's.structure_id',
                's.type_id',
                TypeNames::name('t', 'type_name'),
                'u.name as struct_name',
                'm.itemName as system_name',
                'm.security',
            ]);

        if ($structures->isEmpty()) {
            return collect();
        }

        $rigRows = TypeNames::join(DB::table('corporation_assets as a'), 'a.type_id', 't')
            ->whereIn('a.location_id', $structures->pluck('structure_id')->all())
            ->where('a.location_flag', 'like', 'RigSlot%')
            ->get(['a.location_id', 'a.type_id', TypeNames::name('t', 'type_name')]);

        $rigsByStructure = $rigRows->groupBy('location_id');

        $sourceIds = $rigRows->pluck('type_id')->merge($structures->pluck('type_id'))->map(fn ($id) => (int) $id)->unique()->all();
        $bonuses = $this->bonusRows($sourceIds);
        $filterNames = $this->filterNames($bonuses);
        $groupNames = $this->groupNames(array_diff(
            $structures->pluck('type_id')->map(fn ($id) => (int) $id)->all(),
            StructureTypes::INDUSTRY
        ));

        return $structures->map(function ($s) use ($rigsByStructure, $bonuses, $filterNames, $groupNames) {
            $security = $s->security !== null ? (float) $s->security : null;
            $band = SecurityBand::of($security);

            $rigs = ($rigsByStructure[$s->structure_id] ?? collect())->map(function ($r) use ($bonuses, $filterNames, $band) {
                $rows = $bonuses[(int) $r->type_id] ?? [];

                return [
                    'type_id' => (int) $r->type_id,
                    'name' => $r->type_name ?? ('Rig #' . $r->type_id),
                    'bonuses' => $this->summarise($rows, $band),
                    'targets' => array_values(array_unique(array_filter(array_map(
                        fn ($row) => $filterNames[(int) $row->filter_id] ?? null,
                        $rows
                    )))),
                ];
            })->values()->all();

            return [
                'structure_id' => (int) $s->structure_id,
                'name' => $s->struct_name ?: ('Structure ' . $s->structure_id),
                'type_id' => (int) $s->type_id,
                'type_name' => $s->type_name ?: StructureTypes::name((int) $s->type_id),
                'class' => in_array((int) $s->type_id, StructureTypes::INDUSTRY, true)
                    ? StructureTypes::className((int) $s->type_id)
                    : ($groupNames[(int) $s->type_id] ?? 'Structure'),
                'size' => in_array((int) $s->type_id, StructureTypes::INDUSTRY, true)
                    ? StructureTypes::sizeClass((int) $s->type_id)
                    : null,
                'system_name' => $s->system_name ?: 'Unknown',
                'security' => $security !== null ? round($security, 1) : null,
                'security_class' => SecurityBand::label($band),
                'bonuses' => $this->summarise($bonuses[(int) $s->type_id] ?? [], $band),
                'rigs' => $rigs,
            ];
        })->sortBy('name')->values();
    }

    /**
     * The best saving per activity and kind, as the card shows it. A rig with
     * one row per product group (equipment, ammo, drones) saves the same on
     * each, so the largest stands for all of them.
     *
     * @param  object[]  $rows
     * @return array<int,array{activity:string, material:?float, time:?float, cost:?float}>
     */
    private function summarise(array $rows, ?string $band): array
    {
        $out = [];
        foreach ($rows as $row) {
            $saving = StructureBonus::saving($row, $band);
            if ($saving === null || $saving == 0.0) {
                continue;
            }

            $act = (int) $row->activity_id;
            $out[$act] = $out[$act] ?? ['activity' => IndustryActivity::name($act), 'material' => null, 'time' => null, 'cost' => null];
            $out[$act][$row->bonus] = max($out[$act][$row->bonus] ?? 0.0, $saving);
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * The five industry hulls, plus any structure CCP's data gives an
     * industry bonus of its own. The faction Fortizars build and research
     * too, and only the bonus rows say so.
     *
     * @return int[]
     */
    private function industryStructureTypes(): array
    {
        if (! IndustryData::isInstalled()) {
            return StructureTypes::INDUSTRY;
        }

        $bonused = DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
            ->where('kind', 'multiplier')
            ->distinct()
            ->pluck('source_type_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge(StructureTypes::INDUSTRY, $bonused)));
    }

    /**
     * @param  int[]  $typeIds
     * @return array<int,string>  type => group name
     */
    private function groupNames(array $typeIds): array
    {
        if ($typeIds === [] || ! IndustryData::isInstalled()) {
            return [];
        }

        return DB::table(IndustryData::TABLE_TYPES . ' as t')
            ->join(IndustryData::TABLE_GROUPS . ' as g', 'g.group_id', '=', 't.group_id')
            ->whereIn('t.type_id', array_values($typeIds))
            ->pluck('g.name', 't.type_id')
            ->all();
    }

    /**
     * @param  int[]  $sourceIds
     * @return array<int,object[]>
     */
    private function bonusRows(array $sourceIds): array
    {
        if ($sourceIds === [] || ! IndustryData::isInstalled()) {
            return [];
        }

        return DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
            ->whereIn('source_type_id', $sourceIds)
            ->get()
            ->groupBy('source_type_id')
            ->map(fn ($rows) => $rows->all())
            ->all();
    }

    /** @return array<int,string> */
    private function filterNames(array $bonuses): array
    {
        $ids = [];
        foreach ($bonuses as $rows) {
            foreach ($rows as $row) {
                if ((int) $row->filter_id > 0) {
                    $ids[(int) $row->filter_id] = true;
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        return DB::table(IndustryData::TABLE_FILTERS)
            ->whereIn('filter_id', array_keys($ids))
            ->pluck('name', 'filter_id')
            ->all();
    }
}
