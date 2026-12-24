<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\FacilityBonus;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\SecurityBand;
use IndustryManager\Helpers\StructureTypes;
use IndustryManager\Helpers\TypeNames;

/**
 * The facilities a user can build in, and what the chosen one does to a job.
 *
 * Three kinds. A structure the user's corporation owns, whose rigs are read
 * from SeAT every time so a refit shows at once. A facility an admin added,
 * for structures the corporation uses but doesn't own. An NPC station, which
 * gives no bonus but says which system the work happens in.
 */
class FacilityService
{
    /** CCP's rigSize, on structures and rigs alike. */
    private const RIG_SIZE_ATTRIBUTE = 1547;

    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    /**
     * What the setup page offers.
     *
     * @return array{structures:array, facilities:array, stations:array}
     */
    public function options(): array
    {
        return [
            'structures' => $this->structureOptions(),
            'facilities' => $this->facilityList(),
            'stations' => $this->stationOptions(),
        ];
    }

    /**
     * The facility a setup points at. One that has gone (unanchored, sold,
     * deleted by an admin) resolves to no facility, so nothing applies a
     * bonus the user no longer has.
     */
    public function resolve(array $setup): array
    {
        $none = [
            'found' => false, 'kind' => $setup['facility_kind'] ?? 'station', 'id' => null, 'name' => null,
            'type_id' => null, 'type_name' => null, 'system_id' => null, 'system_name' => null,
            'security' => null, 'band' => null, 'rigs' => [], 'rows' => [], 'targets' => [], 'tax' => null,
        ];

        $id = $setup['facility_id'] ?? null;
        if ($id === null) {
            return $none;
        }

        switch ($setup['facility_kind']) {
            case 'structure':
                $found = $this->ownedStructure((int) $id);
                break;
            case 'facility':
                $found = $this->addedFacility((int) $id);
                break;
            default:
                $found = $this->station((int) $id);
        }

        if ($found === null) {
            return $none;
        }

        $system = $this->systems([(int) $found['system_id']])[(int) $found['system_id']] ?? null;
        $security = $system['security'] ?? null;
        $sources = array_values(array_filter(array_merge([(int) $found['type_id']], array_column($found['rigs'], 'type_id'))));
        $rows = $this->bonusRows($sources);

        return [
            'found' => true,
            'kind' => $setup['facility_kind'],
            'id' => (int) $id,
            'name' => $found['name'],
            'type_id' => $found['type_id'] ? (int) $found['type_id'] : null,
            'type_name' => $found['type_name'] ?? null,
            'system_id' => (int) $found['system_id'] ?: null,
            'system_name' => $system['name'] ?? null,
            'security' => $security,
            'band' => SecurityBand::of($security),
            'rigs' => $found['rigs'],
            'rows' => $rows,
            'targets' => $this->targets($rows),
            'tax' => $found['tax'] ?? null,
        ];
    }

    /** @return array{material:float,time:float,cost:float} */
    public static function multipliers(array $facility, int $activityId, ?int $groupId, ?int $categoryId): array
    {
        if (empty($facility['found'])) {
            return FacilityBonus::NONE;
        }

        return FacilityBonus::multipliers($facility['rows'], $facility['targets'], $activityId, $groupId, $categoryId, $facility['band']);
    }

    // ------------------------------------------------------------------
    // Admin-added facilities
    // ------------------------------------------------------------------

    public function facilityList(): array
    {
        $rows = DB::table(IndustryData::TABLE_FACILITIES)->orderBy('name')->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $rigIds = [];
        foreach ($rows as $r) {
            $rigIds = array_merge($rigIds, self::rigIds($r->rig_type_ids));
        }
        $names = TypeNames::names(array_merge($rigIds, $rows->pluck('structure_type_id')->all()));
        $systems = $this->systems($rows->pluck('solar_system_id')->map(fn ($v) => (int) $v)->all());

        return $rows->map(function ($r) use ($names, $systems) {
            $system = $systems[(int) $r->solar_system_id] ?? null;

            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'structure_type_id' => (int) $r->structure_type_id,
                'type_name' => $names[(int) $r->structure_type_id] ?? StructureTypes::name((int) $r->structure_type_id),
                'system_id' => (int) $r->solar_system_id,
                'system_name' => $system['name'] ?? ('System #' . $r->solar_system_id),
                'security' => $system['security'] ?? null,
                'rigs' => array_map(fn ($id) => ['type_id' => $id, 'name' => $names[$id] ?? ('Rig #' . $id)], self::rigIds($r->rig_type_ids)),
                'tax' => $r->facility_tax !== null ? (float) $r->facility_tax : null,
            ];
        })->all();
    }

    /**
     * @return string|null  what was wrong with the input, or null once saved
     */
    public function addFacility(array $in, ?int $userId): ?string
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            return 'Give the facility a name of up to 100 characters.';
        }

        $type = (int) ($in['structure_type_id'] ?? 0);
        if (! array_key_exists($type, $this->structureTypeChoices())) {
            return 'Pick the structure type.';
        }

        $system = DB::table('mapDenormalize')
            ->where('groupID', 5)
            ->where('itemName', trim((string) ($in['system_name'] ?? '')))
            ->value('itemID');
        if (! $system) {
            return 'No solar system by that name. Check the spelling.';
        }

        $rigChoices = $this->rigChoices();
        $rigs = array_values(array_unique(array_filter(array_map('intval', (array) ($in['rig_type_ids'] ?? [])), fn ($id) => isset($rigChoices[$id]))));
        if (count($rigs) > 3) {
            return 'A structure takes three rigs at most.';
        }
        $wrong = self::wrongSize($type, $rigs, $this->rigSizes(array_merge([$type], $rigs)));
        if ($wrong !== null) {
            return $rigChoices[$wrong] . ' doesn\'t fit that structure. Pick a rig of its size.';
        }

        $tax = $in['facility_tax'] ?? null;
        $tax = is_numeric($tax) ? max(0.0, min(50.0, (float) $tax)) : null;

        DB::table(IndustryData::TABLE_FACILITIES)->insert([
            'name' => $name,
            'structure_type_id' => $type,
            'solar_system_id' => (int) $system,
            'rig_type_ids' => json_encode($rigs),
            'facility_tax' => $tax,
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return null;
    }

    /**
     * The first rig made for another size of structure, or null when they
     * all fit. A size that isn't known fits anything.
     *
     * @param  int[]  $rigs
     * @param  array<int,int>  $sizes  by type id
     */
    public static function wrongSize(int $structure, array $rigs, array $sizes): ?int
    {
        foreach ($rigs as $rig) {
            if (isset($sizes[$structure], $sizes[$rig]) && $sizes[$rig] !== $sizes[$structure]) {
                return $rig;
            }
        }

        return null;
    }

    /** @return array<int,int>  rig size by type id: 2 medium, 3 large, 4 extra large */
    private function rigSizes(array $typeIds): array
    {
        return DB::table('dgmTypeAttributes')
            ->where('attributeID', self::RIG_SIZE_ATTRIBUTE)
            ->whereIn('typeID', $typeIds)
            ->get(['typeID', 'valueInt', 'valueFloat'])
            ->mapWithKeys(fn ($r) => [(int) $r->typeID => (int) ($r->valueInt ?? $r->valueFloat)])
            ->filter()
            ->all();
    }

    public function deleteFacility(int $id): void
    {
        DB::table(IndustryData::TABLE_FACILITIES)->where('id', $id)->delete();
    }

    /**
     * Structures with an industry bonus of their own, by name.
     *
     * @return array<int,string>
     */
    public function structureTypeChoices(): array
    {
        $ids = StructureTypes::INDUSTRY;
        if (IndustryData::isInstalled()) {
            $ids = array_merge($ids, DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
                ->where('kind', 'multiplier')->distinct()->pluck('source_type_id')->map(fn ($v) => (int) $v)->all());
        }
        $names = TypeNames::names($ids);
        $out = [];
        foreach (array_unique($ids) as $id) {
            $out[$id] = $names[$id] ?? StructureTypes::name($id);
        }
        asort($out);

        return $out;
    }

    /**
     * Rigs with an industry bonus, by name.
     *
     * @return array<int,string>
     */
    public function rigChoices(): array
    {
        if (! IndustryData::isInstalled()) {
            return [];
        }

        $ids = DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
            ->where('kind', 'percent')->distinct()->pluck('source_type_id')->map(fn ($v) => (int) $v)->all();
        $names = TypeNames::names($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = $names[$id] ?? ('Rig #' . $id);
        }
        asort($out);

        return $out;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function structureOptions(): array
    {
        return (new StructureService($this->resolver))->forUser()
            ->map(fn ($s) => [
                'id' => $s['structure_id'],
                'name' => $s['name'],
                'type_name' => $s['type_name'],
                'system_name' => $s['system_name'],
                'security' => $s['security'],
                'rigs' => array_column($s['rigs'], 'name'),
            ])
            ->all();
    }

    /**
     * NPC stations where the user has something in a hangar, or a
     * corporation whose hangars they may count has an office.
     */
    private function stationOptions(): array
    {
        $ids = [];

        $chars = $this->resolver->characterIds();
        if ($chars !== []) {
            $ids = DB::table('character_assets')
                ->whereIn('character_id', $chars)
                ->where('location_flag', 'Hangar')
                ->where('location_type', 'station')
                ->distinct()->pluck('location_id')->all();
        }

        $corps = $this->resolver->hangarCorporationIds();
        if ($corps !== []) {
            $ids = array_merge($ids, DB::table('corporation_assets')
                ->whereIn('corporation_id', $corps)
                ->where('location_flag', 'OfficeFolder')
                ->where('location_type', 'station')
                ->distinct()->pluck('location_id')->all());
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $stations = DB::table('staStations')->whereIn('stationID', $ids)->get(['stationID', 'stationName', 'solarSystemID']);
        $systems = $this->systems($stations->pluck('solarSystemID')->map(fn ($v) => (int) $v)->all());

        return $stations->map(fn ($s) => [
            'id' => (int) $s->stationID,
            'name' => $s->stationName,
            'system_name' => $systems[(int) $s->solarSystemID]['name'] ?? null,
            'security' => $systems[(int) $s->solarSystemID]['security'] ?? null,
        ])->sortBy('name')->values()->all();
    }

    private function ownedStructure(int $id): ?array
    {
        $corps = $this->resolver->ownCorporationIds();
        if ($corps === []) {
            return null;
        }

        $s = TypeNames::join(DB::table('corporation_structures as s'), 's.type_id', 't')
            ->leftJoin('universe_structures as u', 'u.structure_id', '=', 's.structure_id')
            ->where('s.structure_id', $id)
            ->whereIn('s.corporation_id', $corps)
            ->first(['s.structure_id', 's.type_id', 's.system_id', 'u.name', TypeNames::name('t', 'type_name')]);
        if (! $s) {
            return null;
        }

        $rigs = TypeNames::join(DB::table('corporation_assets as a'), 'a.type_id', 't')
            ->where('a.location_id', $id)
            ->where('a.location_flag', 'like', 'RigSlot%')
            ->get(['a.type_id', TypeNames::name('t', 'type_name')])
            ->map(fn ($r) => ['type_id' => (int) $r->type_id, 'name' => $r->type_name ?? ('Rig #' . $r->type_id)])
            ->all();

        return [
            'name' => $s->name ?: ('Structure ' . $id),
            'type_id' => (int) $s->type_id,
            'type_name' => $s->type_name ?: StructureTypes::name((int) $s->type_id),
            'system_id' => (int) $s->system_id,
            'rigs' => $rigs,
        ];
    }

    private function addedFacility(int $id): ?array
    {
        foreach ($this->facilityList() as $f) {
            if ($f['id'] === $id) {
                return [
                    'name' => $f['name'],
                    'type_id' => $f['structure_type_id'],
                    'type_name' => $f['type_name'],
                    'system_id' => $f['system_id'],
                    'rigs' => $f['rigs'],
                    'tax' => $f['tax'],
                ];
            }
        }

        return null;
    }

    private function station(int $id): ?array
    {
        $s = DB::table('staStations')->where('stationID', $id)->first(['stationName', 'solarSystemID']);

        return $s ? ['name' => $s->stationName, 'type_id' => null, 'system_id' => (int) $s->solarSystemID, 'rigs' => []] : null;
    }

    /**
     * @param  int[]  $ids
     * @return array<int,array{name:string, security:?float}>
     */
    private function systems(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return DB::table('mapDenormalize')->whereIn('itemID', $ids)->get(['itemID', 'itemName', 'security'])
            ->mapWithKeys(fn ($r) => [(int) $r->itemID => [
                'name' => $r->itemName,
                'security' => $r->security !== null ? (float) $r->security : null,
            ]])->all();
    }

    private function bonusRows(array $sources): array
    {
        if ($sources === [] || ! IndustryData::isInstalled()) {
            return [];
        }

        return DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
            ->whereIn('source_type_id', $sources)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /** @return array<int,array{category?:int[],group?:int[]}> */
    private function targets(array $rows): array
    {
        $filters = array_values(array_unique(array_filter(array_map(fn ($r) => (int) $r['filter_id'], $rows))));
        if ($filters === []) {
            return [];
        }

        $out = [];
        foreach (DB::table(IndustryData::TABLE_FILTER_TARGETS)->whereIn('filter_id', $filters)->get() as $t) {
            $out[(int) $t->filter_id][$t->target_kind][] = (int) $t->target_id;
        }

        return $out;
    }

    /** @return int[] */
    private static function rigIds($json): array
    {
        $ids = is_string($json) ? json_decode($json, true) : null;

        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    }
}
