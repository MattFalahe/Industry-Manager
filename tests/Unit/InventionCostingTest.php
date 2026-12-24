<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\Decryptor;
use IndustryManager\Services\InventionCosting;
use PHPUnit\Framework\TestCase;

class InventionCostingTest extends TestCase
{
    /** Blueprint 700 is invented from 70, or 710 from any of two relics. */
    private const MAP = [
        'products' => [
            700 => [['source' => 70, 'chance' => 0.3, 'runs' => 1]],
            710 => [['source' => 71, 'chance' => 0.26, 'runs' => 20], ['source' => 72, 'chance' => 0.21, 'runs' => 10]],
        ],
        'sources' => [
            70 => ['relic' => false, 'datacores' => [['type_id' => 1, 'quantity' => 2], ['type_id' => 2, 'quantity' => 2]], 'skills' => []],
            71 => ['relic' => true, 'datacores' => [['type_id' => 1, 'quantity' => 3]], 'skills' => []],
            72 => ['relic' => true, 'datacores' => [['type_id' => 1, 'quantity' => 3]], 'skills' => []],
        ],
    ];

    private static function costing(array $prices): InventionCosting
    {
        return new InventionCosting(self::MAP, [], fn (int $t) => $prices[$t] ?? null);
    }

    /** The ME and TE a copy ends up at name the decryptor, but for the pair two of them share. */
    public function test_a_copys_me_and_te_give_away_its_decryptor(): void
    {
        $names = fn (int $me, int $te) => array_map(fn ($id) => Decryptor::LIST[$id]['name'], Decryptor::leaving($me, $te));

        $this->assertSame([0], Decryptor::leaving(2, 4));
        $this->assertCount(1, Decryptor::leaving(4, 14));
        $this->assertCount(2, Decryptor::leaving(3, 2));
        $this->assertStringContainsString('Accelerant', $names(4, 14)[0]);
        $this->assertStringContainsString('Process', $names(5, 10)[0]);
        // Nothing gives this pair, so it reads as invented without one.
        $this->assertSame([0], Decryptor::leaving(9, 18));
        foreach (Decryptor::LIST as $id => $d) {
            $this->assertContains($id, Decryptor::leaving(Decryptor::BASE_ME + $d['me'], Decryptor::BASE_TE + $d['te']));
        }
    }

    public function test_failed_attempts_are_paid_for_by_the_units_made(): void
    {
        $cost = self::costing([1 => 10.0, 2 => 20.0])->perUnit(700, 2, 4, 1);

        // 60 a try, 30% of them work, one run a copy, one unit a run.
        $this->assertEqualsWithDelta(200.0, $cost, 1e-9);
        $this->assertEqualsWithDelta(2.0, self::costing([1 => 10.0, 2 => 20.0])->perUnit(700, 2, 4, 100), 1e-9);
    }

    public function test_the_decryptor_changes_the_price_the_chance_and_the_runs(): void
    {
        $id = Decryptor::leaving(4, 14)[0];
        $d = Decryptor::LIST[$id];
        $cost = self::costing([1 => 10.0, 2 => 20.0, $d['type_id'] => 500.0])->perUnit(700, 4, 14, 1);

        $this->assertEqualsWithDelta((60 + 500) / (0.3 * $d['prob']) / (1 + $d['runs']), $cost, 1e-9);
        $this->assertNull(self::costing([1 => 10.0, 2 => 20.0])->perUnit(700, 4, 14, 1));
    }

    public function test_a_relic_counts_and_the_cheapest_one_is_taken(): void
    {
        $cheap = (100 + 30) / 0.21 / 10;
        $dear = (4000 + 30) / 0.26 / 20;

        $this->assertEqualsWithDelta(min($cheap, $dear), self::costing([1 => 10.0, 71 => 4000.0, 72 => 100.0])->perUnit(710, 2, 4, 1), 1e-9);
        // One relic nobody sells doesn't hide the other.
        $this->assertEqualsWithDelta($dear, self::costing([1 => 10.0, 71 => 4000.0])->perUnit(710, 2, 4, 1), 1e-9);
        $this->assertNull(self::costing([1 => 10.0])->perUnit(710, 2, 4, 1));
    }

    public function test_it_names_everything_that_needs_a_price(): void
    {
        $types = InventionCosting::typesFor(self::MAP, [[700, 2, 4], [710, 4, 14], [12345, 2, 4]]);
        sort($types);
        $expected = [1, 2, 71, 72, Decryptor::LIST[Decryptor::leaving(4, 14)[0]]['type_id']];
        sort($expected);

        $this->assertSame($expected, $types);
        $this->assertTrue(self::costing([])->makes(700));
        $this->assertFalse(self::costing([])->makes(12345));
        $this->assertNull(self::costing([1 => 1.0])->perUnit(12345, 2, 4, 1));
    }
}
