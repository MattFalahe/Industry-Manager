<?php

namespace IndustryManager\Sde;

/**
 * One of CCP's JSONL export zips. Files are read straight out of the zip as
 * streams: nothing is extracted, so nothing is left behind on disk.
 */
class SdeArchive
{
    private \ZipArchive $zip;

    /** dataset name (file name without .jsonl) => name inside the zip */
    private array $entries = [];

    public function __construct(string $path)
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new SdeException('PHP has no zip extension, so the export cannot be read');
        }

        $this->zip = new \ZipArchive();
        if ($this->zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new SdeException('Not a readable zip: ' . basename($path));
        }

        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);
            if (str_ends_with($name, '.jsonl')) {
                $this->entries[basename($name, '.jsonl')] = $name;
            }
        }
    }

    public function has(string $dataset): bool
    {
        return isset($this->entries[$dataset]);
    }

    /** @return string[] the datasets in $wanted this zip does not have */
    public function missing(array $wanted): array
    {
        return array_values(array_filter($wanted, fn ($d) => ! $this->has($d)));
    }

    /**
     * @param  array<int,mixed>|null  $onlyKeys
     * @return \Generator<int,array>
     */
    public function records(string $dataset, ?array $onlyKeys = null): \Generator
    {
        if (! $this->has($dataset)) {
            throw new SdeException("The export has no $dataset.jsonl");
        }

        $stream = $this->zip->getStream($this->entries[$dataset]);
        if ($stream === false) {
            throw new SdeException("Cannot read $dataset.jsonl from the export");
        }

        try {
            yield from JsonlReader::records($stream, $dataset, $onlyKeys);
        } finally {
            fclose($stream);
        }
    }

    /**
     * The build this zip holds, from its _sde.jsonl.
     *
     * @return array{build:int, release_date:?string}
     */
    public function buildInfo(): array
    {
        foreach ($this->records('_sde') as $record) {
            if (($record['_key'] ?? null) === 'sde' && isset($record['buildNumber'])) {
                return [
                    'build' => (int) $record['buildNumber'],
                    'release_date' => isset($record['releaseDate']) ? (string) $record['releaseDate'] : null,
                ];
            }
        }

        throw new SdeException('The export does not say which build it is');
    }

    public function close(): void
    {
        $this->zip->close();
    }
}
