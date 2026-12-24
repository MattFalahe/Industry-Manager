<?php

namespace IndustryManager\Helpers;

use Illuminate\Database\Query\Builder;

/**
 * Industry jobs that still hold a slot and still have something to deliver.
 *
 * SeAT closes a job when ESI reports it delivered. When a character's access
 * lapses first, nothing ever does, and the job stays open in SeAT for good.
 * So a job that ended this long ago and still looks open was closed where
 * SeAT couldn't see it.
 */
class OpenJobs
{
    /** Jobs that will still deliver. A delivered job's output is in a hangar already. */
    public const STATES = ['active', 'paused', 'ready'];

    public const ABANDONED_AFTER_DAYS = 90;

    public static function only(Builder $jobs, string $prefix = ''): Builder
    {
        return $jobs
            ->whereIn($prefix . 'status', self::STATES)
            ->where($prefix . 'end_date', '>', self::cutoff(time()));
    }

    public static function abandoned(string $status, ?string $endDate, int $now): bool
    {
        return in_array($status, self::STATES, true) && $endDate !== null && $endDate <= self::cutoff($now);
    }

    /** SeAT keeps job times in UTC, as 'Y-m-d H:i:s', which sorts as text. */
    public static function cutoff(int $now): string
    {
        return gmdate('Y-m-d H:i:s', $now - self::ABANDONED_AFTER_DAYS * 86400);
    }
}
