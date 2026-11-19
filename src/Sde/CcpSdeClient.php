<?php

namespace IndustryManager\Sde;

use Illuminate\Support\Facades\Http;

/**
 * CCP's static data site, the same host SeAT's own SDE seeder downloads from.
 * No ESI. A check costs one 79-byte request, plus one small change list per
 * build since the last one looked at; only an import downloads the zip.
 */
class CcpSdeClient
{
    public const BASE_URL = 'https://developers.eveonline.com/static-data/tranquility/';

    private const USER_AGENT = 'Industry Manager plugin for SeAT';

    /** @return array{build:int, release_date:?string} */
    public function latest(): array
    {
        $body = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(30)
            ->get(self::BASE_URL . 'latest.jsonl')
            ->throw()
            ->body();

        return self::parseLatest($body);
    }

    /**
     * What one build changed, or null when CCP has no change list for it.
     *
     * @return array{build:int, previous:?int, datasets:array<string,array<string,int[]>>}|null
     */
    public function changes(int $build): ?array
    {
        $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(30)
            ->get(self::BASE_URL . 'changes/' . $build . '.jsonl');

        if (in_array($response->status(), [403, 404], true)) {
            return null;
        }

        return self::parseChanges($response->throw()->body());
    }

    /**
     * Streams the build's zip to $path, so it never sits in memory. The
     * timeout stays under the import job's own, so a slow link fails the
     * import cleanly instead of getting the worker killed mid-download.
     */
    public function download(int $build, string $path): void
    {
        Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(480)
            ->sink($path)
            ->get(self::zipUrl($build))
            ->throw();
    }

    public static function zipUrl(int $build): string
    {
        return self::BASE_URL . 'eve-online-static-data-' . $build . '-jsonl.zip';
    }

    /** @return array{build:int, release_date:?string} */
    public static function parseLatest(string $body): array
    {
        foreach (preg_split('/\R/', trim($body)) as $line) {
            $record = json_decode($line, true);
            if (is_array($record) && ($record['_key'] ?? null) === 'sde' && isset($record['buildNumber'])) {
                return [
                    'build' => (int) $record['buildNumber'],
                    'release_date' => isset($record['releaseDate']) ? (string) $record['releaseDate'] : null,
                ];
            }
        }

        throw new SdeException('CCP did not say which build is the latest');
    }

    /**
     * @return array{build:int, previous:?int, datasets:array<string,array<string,int[]>>}
     */
    public static function parseChanges(string $body): array
    {
        $build = null;
        $previous = null;
        $datasets = [];

        foreach (preg_split('/\R/', trim($body)) as $line) {
            $record = json_decode($line, true);
            if (! is_array($record) || ! isset($record['_key'])) {
                continue;
            }

            if ($record['_key'] === '_meta') {
                $build = isset($record['buildNumber']) ? (int) $record['buildNumber'] : null;
                $previous = isset($record['lastBuildNumber']) ? (int) $record['lastBuildNumber'] : null;
                continue;
            }

            $lists = [];
            foreach ($record as $field => $ids) {
                if ($field !== '_key' && is_array($ids)) {
                    $lists[$field] = array_map('intval', array_filter($ids, 'is_numeric'));
                }
            }
            $datasets[(string) $record['_key']] = $lists;
        }

        if ($build === null) {
            throw new SdeException('The change list does not say which build it is for');
        }

        return ['build' => $build, 'previous' => $previous, 'datasets' => $datasets];
    }
}
