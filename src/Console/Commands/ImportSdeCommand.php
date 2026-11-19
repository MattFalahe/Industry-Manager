<?php

namespace IndustryManager\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Sde\SdeImportService;

class ImportSdeCommand extends Command
{
    protected $signature = 'industry-manager:sde-import
        {--force : Import even when the loaded build is current}
        {--file= : Import this CCP JSONL zip instead of downloading one}
        {--build= : Stay on this build number, or "latest" to follow CCP again}
        {--scheduled : What the schedule runs: asks CCP at most every 20 hours and queues the import}';

    protected $description = 'Import blueprints, schematics and structure bonuses from CCP\'s static data';

    public function handle(SdeImportService $imports): int
    {
        try {
            if ($this->option('file') !== null) {
                return $this->report($imports->importFile((string) $this->option('file')));
            }

            $build = $this->option('build');
            if ($build !== null) {
                if ($build === 'latest') {
                    $imports->pin(null);
                    $this->info('Following CCP\'s latest build again.');
                } elseif (ctype_digit((string) $build)) {
                    $imports->pin((int) $build);
                    $this->info("Pinned to build $build. The daily check leaves it there until --build=latest.");
                } else {
                    $this->error('--build takes a build number or "latest".');

                    return self::FAILURE;
                }
            }

            return $this->report($imports->check((bool) $this->option('force'), (bool) $this->option('scheduled')));
        } catch (\Throwable $e) {
            $this->error('Import failed: ' . $e->getMessage());
            $this->line('The tables keep the build they had.');

            return self::FAILURE;
        }
    }

    private function report(array $outcome): int
    {
        $build = $outcome['build'] !== null ? ' (build ' . $outcome['build'] . ')' : '';

        switch ($outcome['action']) {
            case 'imported':
                $this->info('Imported' . $build . '. ' . $outcome['reason'] . '.');
                $this->printImport((int) $outcome['import_id']);
                break;
            case 'queued':
                $this->info('Import queued' . $build . '. ' . $outcome['reason'] . '.');
                break;
            default:
                $this->line($outcome['reason'] . $build . '.');
        }

        return self::SUCCESS;
    }

    private function printImport(int $importId): void
    {
        $row = DB::table(IndustryData::TABLE_IMPORTS)->where('id', $importId)->first(['row_counts', 'message']);
        if ($row === null) {
            return;
        }

        $counts = json_decode((string) $row->row_counts, true) ?: [];
        $this->table(['Table', 'Rows'], array_map(
            fn ($table, $rows) => [$table, number_format($rows)],
            array_keys($counts),
            $counts
        ));

        if ($row->message) {
            $this->line($row->message . '.');
        }
    }
}
