<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\PriceHolds;
use PHPUnit\Framework\TestCase;

class PriceHoldsTest extends TestCase
{
    public function test_a_view_notes_what_it_needed_and_when(): void
    {
        $notes = PriceHolds::noted(null, [34, 35], 'jita', 100);
        $this->assertSame(['since' => 100, 'settled' => false, 'markets' => ['jita' => [34 => 100, 35 => 100]]], $notes);

        // The same page again that day has nothing to write.
        $this->assertNull(PriceHolds::noted($notes, [34], 'jita', 100));

        $later = PriceHolds::noted($notes, [34, 36], 'jita', 105);
        $this->assertSame([34 => 105, 35 => 100, 36 => 105], $later['markets']['jita']);
        $this->assertSame(100, $later['since']);
        $this->assertSame([34 => 105], PriceHolds::noted($notes, [34], 'amarr', 105)['markets']['amarr']);
    }

    public function test_two_weeks_unused_is_stale(): void
    {
        $notes = ['since' => 1, 'settled' => true, 'markets' => ['jita' => [34 => 100, 35 => 87, 36 => 86], 'amarr' => [34 => 50]]];

        [$keep, $stale] = PriceHolds::split($notes, 100);

        $this->assertSame(['jita' => [34 => 100, 35 => 87]], $keep);
        $this->assertSame(['jita' => [36], 'amarr' => [34]], $stale);
    }
}
