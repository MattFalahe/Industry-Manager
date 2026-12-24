<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Helpers\TypeNames;

/**
 * BlueprintRepository — fast, scoped reads of the SeAT-synced
 * character_blueprints + corporation_blueprints tables.
 *
 * Performance notes (lessons from auditing Blueprint Manager):
 *   - Uses the query builder with one type-name join per source table. No
 *     Eloquent hydration of thousands of rows.
 *   - Owner names are preloaded with two keyed lookups (character_infos,
 *     corporation_infos) and mapped in memory — NOT looked up per row.
 *     (Blueprint Manager's per-row CorporationAsset::first() in a .map() loop
 *     was the N+1 we are deliberately avoiding.)
 *
 * BPO vs BPC: runs == -1 means BPO (matches Blueprint Manager's proven test).
 */
class BlueprintRepository
{
    /** Tech I, Tech II and Tech I structure modules. */
    private const SOLD_META_GROUPS = [1, 2, 54];

    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    /**
     * Normalised blueprint rows visible to the current user.
     *
     * Options:
     *   - owner_type: 'character' | 'corporation' | null (both, default)
     *   - corporation_id: restrict to one corp (permission-checked)
     *   - character_id: restrict to one of the user's characters
     *
     * Each row: type_id, type_name, group_id, me, te, runs, is_bpo, quantity,
     *           owner_id, owner_name, owner_type, location_id
     *
     * @return Collection<int,array>
     */
    public function forUser(array $opts = []): Collection
    {
        $ownerType = $opts['owner_type'] ?? null;
        $onlyCorp = isset($opts['corporation_id']) ? (int) $opts['corporation_id'] : null;
        $onlyChar = isset($opts['character_id']) ? (int) $opts['character_id'] : null;

        $rows = collect();

        if ($ownerType !== 'corporation') {
            $rows = $rows->merge($this->characterBlueprints($onlyChar));
        }

        if ($ownerType !== 'character') {
            $rows = $rows->merge($this->corporationBlueprints($onlyCorp));
        }

        return $rows->values();
    }

    /**
     * @return Collection<int,array>
     */
    private function characterBlueprints(?int $onlyChar): Collection
    {
        $charIds = $this->resolver->characterIds();

        if ($onlyChar !== null) {
            // Only allow filtering to a character the user actually owns.
            $charIds = in_array($onlyChar, $charIds, true) ? [$onlyChar] : [];
        }

        if (empty($charIds)) {
            return collect();
        }

        $names = DB::table('character_infos')
            ->whereIn('character_id', $charIds)
            ->pluck('name', 'character_id');

        return TypeNames::join(DB::table('character_blueprints as b'), 'b.type_id', 't')
            ->whereIn('b.character_id', $charIds)
            ->get([
                'b.type_id',
                'b.character_id as owner_id',
                'b.material_efficiency as me',
                'b.time_efficiency as te',
                'b.runs',
                'b.quantity',
                'b.location_id',
                TypeNames::name('t', 'type_name'),
                TypeNames::groupId('t', 'group_id'),
            ])
            ->map(function ($r) use ($names) {
                return $this->normalize($r, 'character', $names[$r->owner_id] ?? ('Character #' . $r->owner_id));
            });
    }

    /**
     * @return Collection<int,array>
     */
    private function corporationBlueprints(?int $onlyCorp): Collection
    {
        // Default scope is the user's OWN corps (never the all-corps firehose,
        // even for admins). An explicit corporation_id may widen to a specific
        // corp, but only if the user is allowed to see it.
        if ($onlyCorp !== null) {
            if (! $this->resolver->canViewCorporation($onlyCorp)) {
                return collect();
            }
            $corpIds = [$onlyCorp];
        } else {
            $corpIds = $this->resolver->ownCorporationIds();
        }

        if (empty($corpIds)) {
            return collect();
        }

        $names = DB::table('corporation_infos')
            ->whereIn('corporation_id', $corpIds)
            ->pluck('name', 'corporation_id');

        return TypeNames::join(DB::table('corporation_blueprints as b'), 'b.type_id', 't')
            ->whereIn('b.corporation_id', $corpIds)
            ->get([
                'b.type_id',
                'b.corporation_id as owner_id',
                'b.material_efficiency as me',
                'b.time_efficiency as te',
                'b.runs',
                'b.quantity',
                'b.location_id',
                TypeNames::name('t', 'type_name'),
                TypeNames::groupId('t', 'group_id'),
            ])
            ->map(function ($r) use ($names) {
                return $this->normalize($r, 'corporation', $names[$r->owner_id] ?? ('Corporation #' . $r->owner_id));
            });
    }

    /**
     * Shape a raw row into the normalised DTO.
     */
    private function normalize($r, string $ownerType, string $ownerName): array
    {
        $runs = (int) $r->runs;

        return [
            'type_id' => (int) $r->type_id,
            'type_name' => $r->type_name ?? ('Type #' . $r->type_id),
            'group_id' => $r->group_id !== null ? (int) $r->group_id : null,
            'me' => (int) $r->me,
            'te' => (int) $r->te,
            'runs' => $runs,
            'is_bpo' => $runs === -1,
            'quantity' => (int) $r->quantity,
            'units' => self::units((int) $r->quantity),
            'owner_id' => (int) $r->owner_id,
            'owner_name' => $ownerName,
            'owner_type' => $ownerType,
            'location_id' => (int) $r->location_id,
        ];
    }

    /**
     * Which of these blueprints NPCs sell originals of. A copy of any other
     * came from invention, a drop, a loyalty store or someone's trade.
     *
     * CCP gives a few faction and event blueprints a market group too, so
     * what they make decides: only plain Tech I and II goods and Tech I
     * structure modules come from an original anyone can buy.
     *
     * @param  int[]  $typeIds
     * @return array<int,true>  by blueprint
     */
    public function seeded(array $typeIds): array
    {
        $out = [];
        foreach (array_chunk(array_unique($typeIds), 1000) as $ids) {
            $sold = DB::table(IndustryData::TABLE_TYPES . ' as b')
                ->join(IndustryData::TABLE_PRODUCTS . ' as x', 'x.blueprint_type_id', '=', 'b.type_id')
                ->join(IndustryData::TABLE_TYPES . ' as p', 'p.type_id', '=', 'x.product_type_id')
                ->where('x.activity_id', IndustryActivity::MANUFACTURING)
                ->whereIn('b.type_id', $ids)
                ->whereNotNull('b.market_group_id')
                ->where(fn ($q) => $q->whereNull('p.meta_group_id')->orWhereIn('p.meta_group_id', self::SOLD_META_GROUPS))
                ->pluck('b.type_id');
            foreach ($sold as $id) {
                $out[(int) $id] = true;
            }
        }

        return $out;
    }

    /**
     * How many blueprints one row stands for. ESI marks a single original
     * -1 and a copy -2; a positive quantity is a stack of untouched
     * originals, one row for all of them.
     */
    public static function units(int $quantity): int
    {
        return $quantity > 0 ? $quantity : 1;
    }

    /**
     * The best researched blueprint among these: highest ME, then highest TE
     * at that ME. One blueprint, so its ME and TE always go together.
     *
     * @param  iterable<array>  $rows
     */
    public static function best(iterable $rows): ?array
    {
        $best = null;
        foreach ($rows as $row) {
            if ($best === null || [$row['me'], $row['te']] > [$best['me'], $best['te']]) {
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * Copies pooled by ME and TE, with the runs they have left between them.
     *
     * @param  iterable<array>  $copies
     * @return array<int,array{me:int, te:int, runs:int}>
     */
    public static function pool(iterable $copies): array
    {
        $pools = [];
        foreach ($copies as $c) {
            $key = $c['me'] . ':' . $c['te'];
            $pools[$key] ??= ['me' => $c['me'], 'te' => $c['te'], 'runs' => 0];
            $pools[$key]['runs'] += max(0, $c['runs']) * max(1, $c['units']);
        }

        return array_values($pools);
    }

    /**
     * Aggregate the flat rows by blueprint type for a compact library view:
     * one row per type with copy/original counts, the best blueprint's ME and
     * TE, the best original's, and the runs left on copies at each ME and TE.
     *
     * @return Collection<int,array>
     */
    public function groupByType(Collection $rows): Collection
    {
        return $rows->groupBy('type_id')->map(function ($group) {
            $first = $group->first();
            $bpos = $group->where('is_bpo', true);
            $bpcs = $group->where('is_bpo', false);
            $best = self::best($group);
            $original = self::best($bpos);

            return [
                'type_id' => $first['type_id'],
                'type_name' => $first['type_name'],
                'group_id' => $first['group_id'],
                'total' => $group->sum('units'),
                'bpo_count' => $bpos->sum('units'),
                'bpc_count' => $bpcs->sum('units'),
                'best_me' => $best['me'],
                'best_te' => $best['te'],
                'original' => $original ? ['me' => $original['me'], 'te' => $original['te']] : null,
                'copies' => self::pool($bpcs),
                'owners' => $group->pluck('owner_name')->unique()->values()->all(),
            ];
        })->values()->sortBy('type_name')->values();
    }
}
