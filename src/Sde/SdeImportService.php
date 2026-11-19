<?php

namespace IndustryManager\Sde;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use IndustryManager\Helpers\IndustryData;
use IndustryManager\Jobs\ImportSdeJob;

/**
 * Checks CCP for a new build and imports it, from the schedule, the command or
 * the queue. Every import, finished or not, leaves a row in the imports table,
 * which is what Settings and Diagnostics show.
 */
class SdeImportService
{
    /** Held for the whole import, whichever way it was started. */
    public const LOCK = 'industry-manager:sde-import';

    /** The schedule runs hourly so a new install fills within the hour; CCP is asked at most this often. */
    public const CHECK_HOURS = 20;

    /** After a failed import, the schedule waits this long before trying again. */
    public const RETRY_HOURS = 6;

    /** A queued or running import older than this is taken as dead. */
    public const STALE_MINUTES = 30;

    private CcpSdeClient $client;

    public function __construct(?CcpSdeClient $client = null)
    {
        $this->client = $client ?? new CcpSdeClient();
    }

    /**
     * @param  bool  $scheduled  the hourly run: asks CCP at most every 20
     *         hours, waits after a failure, and hands any import to the queue
     * @return array{action:string, reason:string, build:?int, import_id:?int}
     */
    public function check(bool $force = false, bool $scheduled = false): array
    {
        $this->closeStaleAttempts();

        if ($this->attemptInProgress()) {
            return $this->outcome('busy', 'An import is already queued or running');
        }

        $pinned = SdeState::int(SdeState::PINNED);
        $last = $this->lastSuccess();

        if ($scheduled && ! $force) {
            $checkedAt = SdeState::get(SdeState::CHECKED_AT);
            $pinnedLoaded = $pinned === null || ($last !== null && (int) $last->build_number === $pinned);
            if ($last !== null && $pinnedLoaded && $checkedAt !== null && strtotime($checkedAt) > time() - self::CHECK_HOURS * 3600) {
                return $this->outcome('skipped', 'Checked within the last ' . self::CHECK_HOURS . ' hours');
            }

            $failed = DB::table(IndustryData::TABLE_IMPORTS)->orderByDesc('id')->first(['status', 'finished_at']);
            if ($failed !== null && $failed->status === 'failed' && $failed->finished_at !== null
                && strtotime($failed->finished_at) > time() - self::RETRY_HOURS * 3600) {
                return $this->outcome('waiting', 'The last import failed; the next try is up to ' . self::RETRY_HOURS . ' hours after it');
            }
        }

        $latest = null;
        if ($pinned === null) {
            $latest = $this->client->latest();
            SdeState::set(SdeState::LATEST, $latest['build']);
        }
        SdeState::set(SdeState::CHECKED_AT, now()->toDateTimeString());

        $imported = $last !== null ? (int) $last->build_number : null;
        if ($force) {
            $decision = ['import' => true, 'build' => $pinned ?? $latest['build'], 'reason' => 'Forced', 'checked' => null];
        } else {
            $decision = UpdatePlanner::decide(
                $imported,
                $last !== null && $last->finished_at !== null ? strtotime($last->finished_at) : null,
                $pinned,
                SdeState::int(SdeState::CHECKED),
                $latest['build'] ?? null,
                fn (int $build) => $this->client->changes($build),
                $this->sourceTypes(),
                time()
            );
        }

        if (! $decision['import']) {
            if ($decision['checked'] !== null) {
                SdeState::set(SdeState::CHECKED, $decision['checked']);
            }

            return $this->outcome('current', $decision['reason'], $decision['build']);
        }

        $id = $this->recordAttempt($decision['build'], 'download', $scheduled ? 'queued' : 'running');

        if ($scheduled) {
            ImportSdeJob::dispatch($id);

            return $this->outcome('queued', $decision['reason'], $decision['build'], $id);
        }

        $this->runImport($id);

        return $this->outcome('imported', $decision['reason'], $decision['build'], $id);
    }

    /**
     * Imports a zip already on disk, for a box that cannot reach CCP.
     *
     * @return array{action:string, reason:string, build:?int, import_id:?int}
     */
    public function importFile(string $path): array
    {
        if (! is_file($path)) {
            throw new SdeException('No such file: ' . $path);
        }

        $this->closeStaleAttempts();
        if ($this->attemptInProgress()) {
            return $this->outcome('busy', 'An import is already queued or running');
        }

        $id = $this->recordAttempt(null, 'file', 'running');
        $result = $this->runImport($id, $path);

        return $this->outcome('imported', 'From ' . basename($path), $result['build'], $id);
    }

    /**
     * Runs one recorded attempt to the end. The queued job and the command
     * both land here.
     *
     * @return array{build:int, release_date:?string, counts:array<string,int>, notes:string[]}
     */
    public function runImport(int $importId, ?string $file = null): array
    {
        $attempt = DB::table(IndustryData::TABLE_IMPORTS)->where('id', $importId)->first();
        if ($attempt === null) {
            throw new SdeException("No import $importId to run");
        }

        $lock = Cache::lock(self::LOCK, 900);
        if (! $lock->get()) {
            $this->finish($importId, 'failed', 'Another import was running');

            throw new SdeException('Another import is running');
        }

        $download = null;

        try {
            DB::table(IndustryData::TABLE_IMPORTS)->where('id', $importId)->update([
                'status' => 'running',
                'started_at' => now(),
                'updated_at' => now(),
            ]);

            if ($file === null) {
                if ($attempt->build_number === null) {
                    throw new SdeException('The import does not name a build to download');
                }
                $download = $this->downloadPath((int) $attempt->build_number);
                $this->client->download((int) $attempt->build_number, $download);
            }

            $archive = new SdeArchive($file ?? $download);
            try {
                $info = $archive->buildInfo();
                if ($file === null && $info['build'] !== (int) $attempt->build_number) {
                    throw new SdeException("Asked for build {$attempt->build_number}, CCP sent build {$info['build']}");
                }

                $result = (new SdeImporter(new DatabaseRowWriter()))->import($archive);
            } finally {
                $archive->close();
            }

            DB::table(IndustryData::TABLE_IMPORTS)->where('id', $importId)->update([
                'build_number' => $result['build'],
                'release_date' => $result['release_date'] !== null ? date('Y-m-d H:i:s', strtotime($result['release_date'])) : null,
                'row_counts' => json_encode($result['counts']),
            ]);
            $this->finish($importId, 'success', $result['notes'] === [] ? null : implode('. ', $result['notes']));

            $checked = SdeState::int(SdeState::CHECKED);
            if ($checked === null || $checked < $result['build']) {
                SdeState::set(SdeState::CHECKED, $result['build']);
            }

            IndustryData::flush();

            return $result;
        } catch (\Throwable $e) {
            $this->finish($importId, 'failed', $e instanceof SdeException ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage());

            throw $e;
        } finally {
            if ($download !== null && is_file($download)) {
                @unlink($download);
            }
            $lock->release();
        }
    }

    public function pin(?int $build): void
    {
        SdeState::set(SdeState::PINNED, $build);
    }

    /** The last import that succeeded. */
    public function lastSuccess(): ?object
    {
        return DB::table(IndustryData::TABLE_IMPORTS)
            ->where('status', 'success')
            ->orderByDesc('id')
            ->first();
    }

    /** @return int[] structures and rigs the plugin holds bonuses for */
    private function sourceTypes(): array
    {
        return DB::table(IndustryData::TABLE_STRUCTURE_BONUSES)
            ->distinct()
            ->pluck('source_type_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function attemptInProgress(): bool
    {
        return DB::table(IndustryData::TABLE_IMPORTS)
            ->whereIn('status', ['queued', 'running'])
            ->exists();
    }

    /** A worker that died mid-import, or a queue nobody works, must not block every later check. */
    private function closeStaleAttempts(): void
    {
        $cutoff = now()->subMinutes(self::STALE_MINUTES);

        DB::table(IndustryData::TABLE_IMPORTS)
            ->where('status', 'queued')
            ->where('created_at', '<', $cutoff)
            ->update(['status' => 'failed', 'message' => 'Queued but never ran. Is the queue worker running?', 'finished_at' => now(), 'updated_at' => now()]);

        DB::table(IndustryData::TABLE_IMPORTS)
            ->where('status', 'running')
            ->where('updated_at', '<', $cutoff)
            ->update(['status' => 'failed', 'message' => 'Stopped before it finished', 'finished_at' => now(), 'updated_at' => now()]);
    }

    private function recordAttempt(?int $build, string $source, string $status): int
    {
        return (int) DB::table(IndustryData::TABLE_IMPORTS)->insertGetId([
            'build_number' => $build,
            'source' => $source,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function finish(int $importId, string $status, ?string $message): void
    {
        DB::table(IndustryData::TABLE_IMPORTS)->where('id', $importId)->update([
            'status' => $status,
            'message' => $message !== null ? mb_substr($message, 0, 2000) : null,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A fresh file per download, with crash leftovers from earlier runs cleared first. */
    private function downloadPath(int $build): string
    {
        $dir = storage_path('app/industry-manager');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        foreach (glob($dir . '/sde-*.zip') ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }

        return $dir . '/sde-' . $build . '-' . bin2hex(random_bytes(4)) . '.zip';
    }

    /** @return array{action:string, reason:string, build:?int, import_id:?int} */
    private function outcome(string $action, string $reason, ?int $build = null, ?int $importId = null): array
    {
        return ['action' => $action, 'reason' => $reason, 'build' => $build, 'import_id' => $importId];
    }
}
