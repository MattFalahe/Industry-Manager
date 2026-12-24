<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\PiCosting;
use PHPUnit\Framework\TestCase;

class PiCostingTest extends TestCase
{
    /**
     * P0 10 and 11 make P1 20 (3000 of one in, 20 out); two P1 make P2 30
     * (40 each in, 5 out).
     */
    private const RECIPES = [
        20 => ['output' => ['type_id' => 20, 'qty' => 20, 'tier' => 1], 'inputs' => [
            ['type_id' => 10, 'qty' => 3000, 'tier' => 0],
        ]],
        21 => ['output' => ['type_id' => 21, 'qty' => 20, 'tier' => 1], 'inputs' => [
            ['type_id' => 11, 'qty' => 3000, 'tier' => 0],
        ]],
        30 => ['output' => ['type_id' => 30, 'qty' => 5, 'tier' => 2], 'inputs' => [
            ['type_id' => 20, 'qty' => 40, 'tier' => 1],
            ['type_id' => 21, 'qty' => 40, 'tier' => 1],
        ]],
    ];

    private static function costing(array $prices, float $rate = 10.0): PiCosting
    {
        return new PiCosting(fn (int $t) => self::RECIPES[$t] ?? null, fn (int $t) => $prices[$t] ?? null, $rate);
    }

    public function test_ccps_tax_bases(): void
    {
        $this->assertSame(40.0, PiCosting::exportTax(1, 10.0));
        $this->assertSame(20.0, PiCosting::importTax(1, 10.0));
        $this->assertSame(720.0, PiCosting::exportTax(2, 10.0));
        $this->assertSame(0.0, PiCosting::exportTax(null, 10.0));
    }

    public function test_raw_materials_pay_no_import(): void
    {
        // 3000 P0 at 1 ISK, plus export of 20 P1 at 40 each, over 20 units.
        $p1 = self::costing([10 => 1.0, 20 => 500.0])->unit(20);

        $this->assertEqualsWithDelta((3000 + 20 * 40) / 20, $p1['make'], 1e-9);
        $this->assertEqualsWithDelta(40.0, $p1['tax'], 1e-9);
        $this->assertSame('make', $p1['choice']);
        $this->assertTrue($p1['made']);
    }

    public function test_each_input_is_bought_or_made_whichever_is_cheaper(): void
    {
        // P1 20 makes for 190 against 500; P1 21 buys for 100 against 190.
        $p2 = self::costing([10 => 1.0, 11 => 1.0, 20 => 500.0, 21 => 100.0, 30 => 50000.0])->unit(30);

        $import = 40 * 20.0 * 2;
        $export = 5 * 720.0;
        $this->assertEqualsWithDelta((40 * 190 + 40 * 100 + $import + $export) / 5, $p2['make'], 1e-9);
        $this->assertSame('make', $p2['choice']);
        $this->assertSame($p2['make'], $p2['cost']);
    }

    public function test_buying_wins_when_cheaper(): void
    {
        $p2 = self::costing([10 => 1.0, 11 => 1.0, 30 => 100.0])->unit(30);

        $this->assertSame('buy', $p2['choice']);
        $this->assertSame(100.0, $p2['cost']);
        $this->assertNotNull($p2['make']);
    }

    public function test_an_unpriced_raw_material_leaves_making_unknown(): void
    {
        $p2 = self::costing([10 => 1.0, 30 => 9000.0])->unit(30);

        $this->assertNull($p2['make']);
        $this->assertSame('buy', $p2['choice']);
        $this->assertSame(9000.0, $p2['cost']);
        // One price alone is nothing to be cheaper than.
        $this->assertFalse($p2['compared']);
        $this->assertFalse(self::costing([10 => 1.0])->unit(20)['compared']);
        $this->assertTrue(self::costing([10 => 1.0, 20 => 500.0])->unit(20)['compared']);
    }

    public function test_no_tax_at_a_zero_rate(): void
    {
        $p1 = self::costing([10 => 1.0], 0.0)->unit(20);

        $this->assertEqualsWithDelta(150.0, $p1['make'], 1e-9);
        $this->assertSame(0.0, $p1['tax']);
    }
}
