<?php

namespace IndustryManager\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Sde\SdeImportService;
use IndustryManager\Sde\SdeState;
use IndustryManager\Sde\SdeValidator;

/**
 * StatusService — facts about the plugin's static data, shared by the
 * Settings page and the Diagnostics tabs.
 *
 * Row counts are cached per import, so loading either page doesn't COUNT(*)
 * the large tables every time.
 */
class StatusService
{
    private const COUNT_TTL = 300;

    public const SCHEDULED_COMMAND = 'industry-manager:sde-import --scheduled';

    /**
     * @return array{installed:bool, version:?string, tables:array}
     */
    public function sdeStatus(): array
    {
        $tables = [];
        foreach (IndustryData::DATA_TABLES as $t) {
            $exists = IndustryData::hasTable($t);
            $tables[$t] = [
                'exists' => $exists,
                'rows' => $exists ? $this->countTable($t) : 0,
                'minimum' => SdeValidator::MINIMUM_ROWS[$t] ?? 0,
            ];
        }

        return [
            'installed' => IndustryData::isInstalled(),
            'version' => $this->sdeVersion(),
            'tables' => $tables,
        ];
    }

    /**
     * @return array{last_success:?object, last_attempt:?object, pinned:?int, latest:?int, checked_at:?string}
     */
    public function importState(): array
    {
        try {
            return [
                'last_success' => (new SdeImportService())->lastSuccess(),
                'last_attempt' => DB::table(IndustryData::TABLE_IMPORTS)->orderByDesc('id')->first(),
                'pinned' => SdeState::int(SdeState::PINNED),
                'latest' => SdeState::int(SdeState::LATEST),
                'checked_at' => SdeState::get(SdeState::CHECKED_AT),
            ];
        } catch (\Throwable $e) {
            return ['last_success' => null, 'last_attempt' => null, 'pinned' => null, 'latest' => null, 'checked_at' => null];
        }
    }

    /** @return Collection<int,object> newest first */
    public function recentImports(int $limit = 15): Collection
    {
        try {
            return DB::table(IndustryData::TABLE_IMPORTS)->orderByDesc('id')->limit($limit)->get();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Health checks, each ['label', 'status' => ok|warn|info, 'message'].
     *
     * @return array<int,array{label:string, status:string, message:string}>
     */
    public function importChecks(): array
    {
        $state = $this->importState();
        $last = $state['last_success'];
        $attempt = $state['last_attempt'];
        $checks = [];

        $checks[] = $last !== null
            ? $this->check('Static data loaded', 'ok', 'Build ' . $last->build_number . ', imported ' . $last->finished_at . ' UTC.')
            : $this->check('Static data loaded', 'warn', 'Nothing imported yet. The hourly schedule imports it within the hour, or run industry-manager:sde-import.');

        if ($state['pinned'] !== null) {
            $checks[] = $this->check('Build', 'info', 'Pinned to build ' . $state['pinned'] . '. Run industry-manager:sde-import --build=latest to follow CCP again.');
        } elseif ($last !== null && $state['latest'] !== null) {
            $checks[] = (int) $last->build_number >= $state['latest']
                ? $this->check('Build', 'ok', 'Build ' . $last->build_number . ' is CCP\'s latest.')
                : $this->check('Build', 'info', 'CCP is on build ' . $state['latest'] . '. Nothing Industry Manager holds changed since build ' . $last->build_number . ', or the next import picks it up.');
        }

        if ($attempt !== null && $attempt->status === 'failed') {
            $checks[] = $this->check('Last import', 'warn', 'Failed ' . $attempt->finished_at . ' UTC: ' . $attempt->message . ' The tables kept the build they had.');
        } elseif ($attempt !== null && in_array($attempt->status, ['queued', 'running'], true)) {
            $checks[] = $this->check('Last import', 'info', 'Build ' . ($attempt->build_number ?? '?') . ' is ' . $attempt->status . ' since ' . $attempt->created_at . ' UTC.');
        }

        $checkedAt = $state['checked_at'];
        if ($checkedAt === null) {
            $checks[] = $this->check('Update check', 'info', 'CCP has not been asked for a new build yet.');
        } elseif (strtotime($checkedAt) < time() - 2 * 86400) {
            $checks[] = $this->check('Update check', 'warn', 'Last asked CCP ' . $checkedAt . ' UTC, over two days ago. Is the schedule running?');
        } else {
            $checks[] = $this->check('Update check', 'ok', 'Last asked CCP ' . $checkedAt . ' UTC. It asks at most every ' . SdeImportService::CHECK_HOURS . ' hours once a build is loaded.');
        }

        try {
            $scheduled = DB::table('schedules')->where('command', self::SCHEDULED_COMMAND)->exists();
            $checks[] = $scheduled
                ? $this->check('Schedule', 'ok', 'The hourly check is in SeAT\'s schedule.')
                : $this->check('Schedule', 'warn', 'The hourly check is not in SeAT\'s schedule. Restarting SeAT runs the seeders that add it.');
        } catch (\Throwable $e) {
            $checks[] = $this->check('Schedule', 'info', 'Could not read SeAT\'s schedule.');
        }

        $checks[] = class_exists(\ZipArchive::class)
            ? $this->check('PHP zip extension', 'ok', 'Present, so the export can be read.')
            : $this->check('PHP zip extension', 'warn', 'Missing. CCP ships the export as a zip, so nothing can be imported.');

        return $checks;
    }

    /**
     * Coverage sanity: how many blueprints have a manufacturing recipe, and the
     * material/product row counts. Helps confirm the import was complete.
     */
    public function recipeCoverage(): array
    {
        if (! IndustryData::isInstalled()) {
            return ['manufacturing_blueprints' => 0, 'reaction_formulas' => 0, 'material_rows' => 0, 'structure_bonuses' => 0];
        }

        return Cache::remember('im:coverage:' . IndustryData::recipeVersion(), self::COUNT_TTL, function () {
            return [
                'manufacturing_blueprints' => (int) DB::table(IndustryData::TABLE_PRODUCTS)
                    ->where('activity_id', IndustryActivity::MANUFACTURING)->distinct()->count('blueprint_type_id'),
                'reaction_formulas' => (int) DB::table(IndustryData::TABLE_PRODUCTS)
                    ->where('activity_id', IndustryActivity::REACTIONS)->distinct()->count('blueprint_type_id'),
                'material_rows' => (int) DB::table(IndustryData::TABLE_MATERIALS)->count(),
                'structure_bonuses' => (int) DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)->count(),
            ];
        });
    }

    /** Build of the last import that succeeded. */
    public function sdeVersion(): ?string
    {
        $version = IndustryData::recipeVersion();

        return $version === 'none' ? null : strstr($version, '-', true);
    }

    public function cacheDriver(): string
    {
        try {
            return (string) config('cache.default', 'unknown');
        } catch (\Throwable $e) {
            return 'unknown';
        }
    }

    private function countTable(string $table): int
    {
        return Cache::remember('im:rowcount:' . $table . ':' . IndustryData::recipeVersion(), self::COUNT_TTL, function () use ($table) {
            try {
                return (int) DB::table($table)->count();
            } catch (\Throwable $e) {
                return 0;
            }
        });
    }

    private function check(string $label, string $status, string $message): array
    {
        return ['label' => $label, 'status' => $status, 'message' => $message];
    }
}
