<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\OpenJobs;
use IndustryManager\Services\JobsService;
use PHPUnit\Framework\TestCase;

class JobsServiceTest extends TestCase
{
    private const NOW = 1763520000; // 2025-11-19 02:40:00 UTC

    /** ESI leaves a finished job "active" until someone delivers it. */
    public function test_an_active_job_past_its_end_is_ready_to_deliver(): void
    {
        $this->assertSame('ready', JobsService::state('active', '2025-11-19 02:39:59', self::NOW));
        $this->assertSame('ready', JobsService::state('active', '2025-11-19 02:40:00', self::NOW));
        $this->assertSame('in_progress', JobsService::state('active', '2025-11-19 02:40:01', self::NOW));
    }

    /** SeAT stores EVE time, and EVE time is UTC whatever the server's zone. */
    public function test_the_end_date_is_read_as_utc(): void
    {
        $zone = date_default_timezone_get();
        // Read as New York time this would end at 07:39 UTC, still running.
        date_default_timezone_set('America/New_York');
        try {
            $this->assertSame('ready', JobsService::state('active', '2025-11-19 02:39:00', self::NOW));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function test_other_statuses_pass_through(): void
    {
        foreach (['ready', 'paused', 'delivered', 'cancelled', 'reverted'] as $status) {
            $this->assertSame($status, JobsService::state($status, '2025-11-01 00:00:00', self::NOW));
        }
        foreach (['delivered', 'cancelled', 'reverted'] as $status) {
            $this->assertSame($status, JobsService::state($status, '2020-01-01 00:00:00', self::NOW));
        }
    }

    /** SeAT keeps a job open for good when it loses access before the delivery. */
    public function test_a_job_open_long_after_its_end_was_never_seen_closed(): void
    {
        foreach (['active', 'ready', 'paused'] as $status) {
            $this->assertSame('abandoned', JobsService::state($status, '2025-08-21 02:40:00', self::NOW));
        }
        $this->assertSame('ready', JobsService::state('active', '2025-08-21 02:40:01', self::NOW));
        $this->assertSame('2025-08-21 02:40:00', OpenJobs::cutoff(self::NOW));
        $this->assertFalse(OpenJobs::abandoned('active', null, self::NOW));
    }

    public function test_an_active_job_without_an_end_date_is_still_in_progress(): void
    {
        $this->assertSame('in_progress', JobsService::state('active', null, self::NOW));
    }

    /** Jobs still to deal with first, soonest end on top; history after, newest first. */
    public function test_the_board_opens_on_running_jobs_and_ends_on_old_history(): void
    {
        $jobs = [
            ['id' => 'old-delivery', 'state' => 'delivered', 'end_date' => '2025-02-28 10:00:00'],
            ['id' => 'late-running', 'state' => 'in_progress', 'end_date' => '2025-11-25 00:00:00'],
            ['id' => 'cancelled', 'state' => 'cancelled', 'end_date' => '2025-10-01 00:00:00'],
            ['id' => 'paused', 'state' => 'paused', 'end_date' => '2025-11-20 00:00:00'],
            ['id' => 'ready', 'state' => 'ready', 'end_date' => '2025-11-18 00:00:00'],
            ['id' => 'new-delivery', 'state' => 'delivered', 'end_date' => '2025-11-17 00:00:00'],
            ['id' => 'soon-running', 'state' => 'in_progress', 'end_date' => '2025-11-19 06:00:00'],
        ];

        $this->assertSame(
            ['soon-running', 'late-running', 'ready', 'paused', 'new-delivery', 'cancelled', 'old-delivery'],
            array_column(JobsService::sort($jobs), 'id')
        );
    }
}
