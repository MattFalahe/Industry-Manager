<?php

namespace IndustryManager\Sde;

/**
 * Reads CCP's JSONL files one record at a time, so a 150 MB file never sits in
 * memory whole.
 */
class JsonlReader
{
    /**
     * @param  resource  $stream
     * @param  array<int,mixed>|null  $onlyKeys  when set, records whose _key is
     *         not in it are skipped before decoding. typeDogma holds every type
     *         in the game and only a few hundred of them matter.
     * @return \Generator<int,array>
     */
    public static function records($stream, string $dataset, ?array $onlyKeys = null): \Generator
    {
        $line = 0;
        while (($text = fgets($stream)) !== false) {
            $line++;
            $text = trim($text);
            if ($line === 1) {
                $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
            }
            if ($text === '') {
                continue;
            }

            if ($onlyKeys !== null && preg_match('/^\{\s*"_key"\s*:\s*(\d+)/', $text, $m) && ! isset($onlyKeys[(int) $m[1]])) {
                continue;
            }

            $record = json_decode($text, true);
            if (! is_array($record)) {
                throw new SdeException("$dataset line $line is not valid JSON");
            }

            yield $record;
        }
    }
}
