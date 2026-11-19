<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\Format;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public function test_a_duration_reads_the_way_the_game_shows_it(): void
    {
        $this->assertSame('1d 2h', Format::duration(93600));
        $this->assertSame('3h 20m', Format::duration(12000));
        $this->assertSame('45s', Format::duration(45));
        $this->assertSame('1m 1s', Format::duration(61));
        $this->assertSame('1h', Format::duration(3601));
        $this->assertSame('0s', Format::duration(0));
        $this->assertSame('0s', Format::duration(-5));
    }

    public function test_a_percent_drops_the_zeros_it_does_not_need(): void
    {
        $this->assertSame('3.8', Format::percent(3.8));
        $this->assertSame('20', Format::percent(20.0));
        $this->assertSame('4.56', Format::percent(4.56));
        $this->assertSame('0', Format::percent(0.0));
    }

    public function test_savings_list_only_the_bonuses_there_are(): void
    {
        $this->assertSame(
            ['material' => '-1% material', 'time' => '-15% time', 'cost' => '-3% cost'],
            Format::savings(['material' => 1.0, 'time' => 15.0, 'cost' => 3.0])
        );
        $this->assertSame(['time' => '-20% time'], Format::savings(['material' => null, 'time' => 20.0, 'cost' => null]));
        $this->assertSame([], Format::savings([]));
    }
}
