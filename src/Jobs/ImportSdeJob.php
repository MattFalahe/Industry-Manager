<?php

namespace IndustryManager\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use IndustryManager\Sde\SdeException;
use IndustryManager\Sde\SdeImportService;

/**
 * Downloads and imports one CCP build, queued by the hourly check so the
 * scheduler never waits on a 95 MB download.
 */
class ImportSdeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** Well under the queue's 960 second retry_after. An import takes seconds; the download is most of it. */
    public int $timeout = 600;

    public int $backoff = 300;

    public function __construct(public int $importId)
    {
    }

    /** One import at a time. A second one would only fetch the same build again. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('industry-manager:sde-import-job'))->dontRelease()->expireAfter(900)];
    }

    public function handle(SdeImportService $imports): void
    {
        try {
            $imports->runImport($this->importId);
        } catch (SdeException $e) {
            // Bad data or a busy lock: trying the same download again changes nothing.
            $this->fail($e);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::warning('[Industry Manager] static data import ' . $this->importId . ' failed; the tables keep the previous build: ' . $exception->getMessage());
    }
}
