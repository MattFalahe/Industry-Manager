<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\TypeNames;

/**
 * JobsService — reads SeAT-synced industry jobs (character + corporation) for
 * the current user's scope. Pure read; SeAT already polls these tables.
 *
 * Names (blueprint, product, installer, facility) are resolved with joins, not
 * per-row lookups. No ESI.
 */
class JobsService
{
    private CharacterResolver $resolver;

    public function __construct(?CharacterResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new CharacterResolver();
    }

    /**
     * @return array{jobs:Collection, counts:array}
     */
    public function forUser(): array
    {
        $charIds = $this->resolver->characterIds();
        $corpIds = $this->resolver->ownCorporationIds();

        $jobs = collect();

        if (! empty($charIds)) {
            $jobs = $jobs->merge($this->characterJobs($charIds));
        }
        if (! empty($corpIds)) {
            $jobs = $jobs->merge($this->corporationJobs($corpIds));
        }

        $now = time();
        $jobs = collect(self::sort($jobs->map(fn ($job) => $job + [
            'state' => self::state((string) $job['status'], $job['end_date'], $now),
        ])->all()));

        $counts = [
            'in_progress' => $jobs->where('state', 'in_progress')->count(),
            'ready' => $jobs->where('state', 'ready')->count(),
            'delivered' => $jobs->where('state', 'delivered')->count(),
            'paused' => $jobs->where('state', 'paused')->count(),
            'total' => $jobs->count(),
        ];

        return ['jobs' => $jobs, 'counts' => $counts];
    }

    /**
     * What the board calls a job. ESI keeps a finished job "active" until
     * someone delivers it, so an active job past its end date is ready, not
     * in progress.
     */
    public static function state(string $status, ?string $endDate, int $now): string
    {
        if ($status !== 'active') {
            return $status;
        }

        $end = $endDate !== null ? strtotime($endDate . ' UTC') : false;

        return $end !== false && $end <= $now ? 'ready' : 'in_progress';
    }

    /**
     * Jobs still to deal with come first, soonest end at the top; history
     * follows, newest first. SeAT keeps every job it has seen, so oldest
     * first would open the board on months-old deliveries.
     *
     * @param  array[]  $jobs  each with 'state' and 'end_date'
     * @return array[]
     */
    public static function sort(array $jobs): array
    {
        $rank = ['in_progress' => 0, 'ready' => 1, 'paused' => 2];

        usort($jobs, function (array $a, array $b) use ($rank): int {
            $ra = $rank[$a['state']] ?? 3;
            $rb = $rank[$b['state']] ?? 3;
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }

            return $ra < 3
                ? strcmp((string) $a['end_date'], (string) $b['end_date'])
                : strcmp((string) $b['end_date'], (string) $a['end_date']);
        });

        return $jobs;
    }

    private function characterJobs(array $charIds): Collection
    {
        $names = DB::table('character_infos')->whereIn('character_id', $charIds)->pluck('name', 'character_id');

        $query = TypeNames::join(DB::table('character_industry_jobs as j'), 'j.blueprint_type_id', 'bt');

        return TypeNames::join($query, 'j.product_type_id', 'pt')
            ->leftJoin('universe_structures as u', 'u.structure_id', '=', 'j.facility_id')
            ->whereIn('j.character_id', $charIds)
            ->get([
                'j.job_id', 'j.character_id as owner_id', 'j.activity_id', 'j.runs', 'j.status',
                'j.start_date', 'j.end_date', 'j.installer_id', 'j.product_type_id',
                TypeNames::name('bt', 'blueprint_name'), TypeNames::name('pt', 'product_name'), 'u.name as facility_name',
            ])
            ->map(fn ($r) => $this->normalize($r, 'character', $names[$r->installer_id] ?? null));
    }

    private function corporationJobs(array $corpIds): Collection
    {
        $query = TypeNames::join(DB::table('corporation_industry_jobs as j'), 'j.blueprint_type_id', 'bt');
        $jobs = TypeNames::join($query, 'j.product_type_id', 'pt')
            ->leftJoin('universe_structures as u', 'u.structure_id', '=', 'j.facility_id')
            ->whereIn('j.corporation_id', $corpIds)
            ->get([
                'j.job_id', 'j.corporation_id as owner_id', 'j.activity_id', 'j.runs', 'j.status',
                'j.start_date', 'j.end_date', 'j.installer_id', 'j.product_type_id',
                TypeNames::name('bt', 'blueprint_name'), TypeNames::name('pt', 'product_name'), 'u.name as facility_name',
            ]);

        $installerIds = $jobs->pluck('installer_id')->unique()->filter()->all();
        $names = DB::table('character_infos')->whereIn('character_id', $installerIds)->pluck('name', 'character_id');

        return $jobs->map(fn ($r) => $this->normalize($r, 'corporation', $names[$r->installer_id] ?? null));
    }

    private function normalize($r, string $ownerType, ?string $installerName): array
    {
        return [
            'job_id' => (int) $r->job_id,
            'owner_type' => $ownerType,
            'activity_id' => (int) $r->activity_id,
            'activity_name' => IndustryActivity::name((int) $r->activity_id),
            'activity_icon' => IndustryActivity::icon((int) $r->activity_id),
            'blueprint_name' => $r->blueprint_name ?? 'Unknown blueprint',
            'product_name' => $r->product_name ?? null,
            'runs' => (int) $r->runs,
            'status' => $r->status,
            'start_date' => $r->start_date,
            'end_date' => $r->end_date,
            'installer_id' => (int) $r->installer_id,
            'installer_name' => $installerName ?? ('Character #' . (int) $r->installer_id),
            'facility_name' => $r->facility_name ?? null,
        ];
    }
}
