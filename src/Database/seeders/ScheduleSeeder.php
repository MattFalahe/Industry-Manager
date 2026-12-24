<?php

namespace IndustryManager\Database\Seeders;

use Seat\Services\Seeding\AbstractScheduleSeeder;

/**
 * Industry Manager's schedules.
 *
 * AbstractScheduleSeeder only adds rows that are missing, so an operator's
 * own changes to these are kept on every update. A schedule that has to
 * change goes in getDeprecatedSchedules() and comes back as a new entry.
 */
class ScheduleSeeder extends AbstractScheduleSeeder
{
    public function getSchedules(): array
    {
        return [
            // Hourly so a new install has recipes within the hour. Once a
            // build is loaded, CCP is asked at most every 20 hours, and the
            // 95 MB download only happens when something the plugin holds
            // changed, in a queued job.
            [
                'command' => 'industry-manager:sde-import --scheduled',
                'expression' => '23 * * * *',
                'allow_overlap' => false,
                'allow_maintenance' => false,
                'ping_before' => null,
                'ping_after' => null,
            ],
            // Once a day is plenty for something that waits two weeks, and
            // early morning is after the nightly work of SeAT and the others.
            [
                'command' => 'industry-manager:release-prices',
                'expression' => '41 5 * * *',
                'allow_overlap' => false,
                'allow_maintenance' => false,
                'ping_before' => null,
                'ping_after' => null,
            ],
        ];
    }

    public function getDeprecatedSchedules(): array
    {
        return [];
    }
}
