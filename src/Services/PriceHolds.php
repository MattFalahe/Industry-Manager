<?php

namespace IndustryManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Which prices the pages still use, so the rest can be given back.
 *
 * Every page asks Manager Core to keep the prices it shows fresh, and
 * Manager Core keeps them until it is told to stop. So each request is noted
 * here with its day, and a price no page has needed for two weeks is given
 * up. Opening the page again asks for it afresh.
 *
 * The notes live in the cache. If that is cleared, nothing is given up until
 * two weeks of them have built up again, and then everything not in them
 * goes, which also clears out whatever was held before they were kept.
 */
class PriceHolds
{
    public const KEEP_DAYS = 14;

    private const KEY = 'im:price-holds:v1';

    /** @param  int[]  $typeIds */
    public function note(array $typeIds, string $market): void
    {
        $today = self::day(time());
        // Most views need nothing new, and a read is all those cost.
        if (self::noted(Cache::get(self::KEY), $typeIds, $market, $today) === null) {
            return;
        }

        $this->change(fn (?array $notes) => self::noted($notes, $typeIds, $market, $today));
    }

    /**
     * Gives up what no page has needed for KEEP_DAYS.
     *
     * @return array{state:string, released:int, kept:int}
     *         state: released, learning (notes too young to go by), failed, or unavailable
     */
    public function release(PriceService $prices): array
    {
        if (! $prices->available()) {
            return ['state' => 'unavailable', 'released' => 0, 'kept' => 0];
        }

        $today = self::day(time());
        $notes = Cache::get(self::KEY);
        if (! is_array($notes) || $today - $notes['since'] < self::KEEP_DAYS) {
            // Starts the clock on an install whose pages nobody has opened yet.
            $this->change(fn (?array $now) => $now ?? self::blank($today));

            return ['state' => 'learning', 'released' => 0, 'kept' => self::count($notes['markets'] ?? [])];
        }

        [$keep, $stale] = self::split($notes, $today);
        if (empty($notes['settled'])) {
            // Manager Core doesn't say what a plugin holds, so the first time
            // round everything goes and what is in use is asked for again.
            $released = $prices->letGo();
            foreach ($released === null ? [] : $keep as $market => $types) {
                $prices->subscribe(array_keys($types), (string) $market);
            }
            $released = $released === null ? null : $released - self::count($keep);
        } else {
            $released = 0;
            foreach ($stale as $market => $types) {
                $held = $prices->letGo((string) $market, $types);
                $released = $held === null || $released === null ? null : $released + $held;
            }
        }
        // The notes stay as they are, so the next run tries the same again.
        if ($released === null) {
            return ['state' => 'failed', 'released' => 0, 'kept' => self::count($keep)];
        }

        // Read again under the lock: a page opened meanwhile keeps its note.
        $this->change(function (?array $now) use ($today) {
            $now ??= self::blank($today);

            return ['since' => $now['since'], 'settled' => true, 'markets' => self::split($now, $today)[0]];
        });

        return ['state' => 'released', 'released' => max(0, $released), 'kept' => self::count($keep)];
    }

    /**
     * The notes with these types needed today, or null when they say so already.
     *
     * @param  int[]  $typeIds
     */
    public static function noted(?array $notes, array $typeIds, string $market, int $today): ?array
    {
        $notes ??= self::blank($today);
        $changed = false;
        foreach ($typeIds as $type) {
            if (($notes['markets'][$market][$type] ?? null) !== $today) {
                $notes['markets'][$market][$type] = $today;
                $changed = true;
            }
        }

        return $changed ? $notes : null;
    }

    /**
     * @return array{0: array<string,array<int,int>>, 1: array<string,int[]>}
     *         what is still in use, as noted, and what isn't, both by market
     */
    public static function split(array $notes, int $today): array
    {
        $keep = [];
        $stale = [];
        foreach ($notes['markets'] as $market => $types) {
            foreach ($types as $type => $day) {
                if ($today - $day >= self::KEEP_DAYS) {
                    $stale[$market][] = $type;
                } else {
                    $keep[$market][$type] = $day;
                }
            }
        }

        return [$keep, $stale];
    }

    private static function blank(int $today): array
    {
        return ['since' => $today, 'settled' => false, 'markets' => []];
    }

    private static function count(array $markets): int
    {
        return array_sum(array_map('count', $markets));
    }

    private static function day(int $time): int
    {
        return intdiv($time, 86400);
    }

    /** @param  callable(?array):?array  $change  the notes as they should be, or null to leave them */
    private function change(callable $change): void
    {
        try {
            // Two pages opened at once would otherwise drop each other's notes.
            Cache::lock(self::KEY . ':lock', 10)->block(3, function () use ($change) {
                $notes = Cache::get(self::KEY);
                $next = $change(is_array($notes) ? $notes : null);
                if ($next !== null) {
                    Cache::forever(self::KEY, $next);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('[Industry Manager] Could not note which prices are in use: ' . $e->getMessage());
        }
    }
}
