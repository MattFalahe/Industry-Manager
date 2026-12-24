<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Services\BuildCosting;
use IndustryManager\Services\BuildPlanner;
use IndustryManager\Services\CostLedger;
use PHPUnit\Framework\TestCase;

class BuildCostingTest extends TestCase
{
    /**
     * A ship (100) from a component (110), a reaction product (200) and a
     * mineral (300). The component takes the reaction product and the
     * mineral; the reaction makes 100 a run from a moon material (400).
     */
    private const RECIPES = [
        1000 => ['product' => 100, 'qty' => 1, 'time' => 3600, 'materials' => [110 => 1, 200 => 30, 300 => 100]],
        1100 => ['product' => 110, 'qty' => 1, 'time' => 600, 'materials' => [200 => 30, 300 => 50]],
        2000 => ['product' => 200, 'qty' => 100, 'time' => 10800, 'materials' => [400 => 100]],
    ];

    private const BUILDABLE = [110 => [1100, IndustryActivity::MANUFACTURING], 200 => [2000, IndustryActivity::REACTIONS]];

    private const PRICES = [300 => 10.0, 400 => 5.0, 200 => 8.0, 110 => 600.0, 100 => 3000.0];

    private static function recipe(int $bp, int $activity): ?array
    {
        $r = self::RECIPES[$bp] ?? null;
        if ($r === null) {
            return null;
        }

        $materials = [];
        foreach ($r['materials'] as $type => $qty) {
            $materials[] = ['type_id' => $type, 'name' => 'Type ' . $type, 'base_quantity' => $qty];
        }

        return [
            'blueprint_type_id' => $bp,
            'blueprint_name' => 'Blueprint ' . $bp,
            'activity_id' => $activity,
            'product_type_id' => $r['product'],
            'product_quantity' => $r['qty'],
            'time' => $r['time'],
            'materials' => $materials,
        ];
    }

    private static function costing(array $prices = self::PRICES, array $options = []): BuildCosting
    {
        return new BuildCosting(
            fn (int $bp, int $activity) => self::recipe($bp, $activity),
            fn (int $type) => self::BUILDABLE[$type] ?? null,
            fn () => ['material' => 1.0, 'time' => 1.0],
            fn (int $type) => $prices[$type] ?? null,
            $options + ['component_me' => 0]
        );
    }

    private static function plan(callable $buildable): array
    {
        return (new BuildPlanner(
            fn (int $bp, int $activity) => self::recipe($bp, $activity),
            $buildable,
            fn () => ['material' => 1.0, 'time' => 1.0],
            fn () => 1.0,
            [],
            ['component_me' => 0, 'component_te' => 0]
        ))->plan(1000, IndustryActivity::MANUFACTURING, 1, 0, 0);
    }

    public function test_a_part_is_built_while_building_is_cheaper(): void
    {
        $part = self::costing()->part(200);

        // 100 moon material at 5 makes 100 units: 5 a unit against 8 to buy.
        $this->assertSame(5.0, $part['build']);
        $this->assertSame(8.0, $part['buy']);
        $this->assertSame(BuildCosting::BUILD, $part['choice']);
    }

    public function test_a_part_is_bought_when_buying_is_cheaper(): void
    {
        $part = self::costing()->part(110);

        // 30 reaction product at 5 and 50 mineral at 10.
        $this->assertSame(650.0, $part['build']);
        $this->assertSame(BuildCosting::BUY, $part['choice']);
        $this->assertTrue(self::costing()->buys(110));
        $this->assertFalse(self::costing()->buys(200));

        $dearer = self::costing([110 => 700.0] + self::PRICES);
        $this->assertSame(BuildCosting::BUILD, $dearer->part(110)['choice']);
    }

    public function test_without_a_price_for_an_input_the_part_is_built(): void
    {
        $prices = self::PRICES;
        unset($prices[400]);
        $costing = self::costing($prices);

        $this->assertNull($costing->part(200)['build']);
        $this->assertSame(BuildCosting::BUILD, $costing->part(200)['choice']);
        $this->assertNull($costing->part(110)['build']);
        $this->assertSame(BuildCosting::BUILD, $costing->part(110)['choice']);
    }

    public function test_without_any_prices_everything_is_built(): void
    {
        $costing = self::costing([]);

        $this->assertSame(BuildCosting::BUILD, $costing->part(110)['choice']);
        $this->assertSame(BuildCosting::BUILD, $costing->part(200)['choice']);
        $this->assertSame(BuildCosting::BUY, $costing->part(300)['choice']);
    }

    public function test_a_choice_overrides_the_prices(): void
    {
        $costing = self::costing(self::PRICES, ['overrides' => [200 => 'buy', 110 => 'build', 300 => 'build']]);

        $this->assertSame(BuildCosting::BUY, $costing->part(200)['choice']);
        $this->assertTrue($costing->part(200)['forced']);
        // Bought at 8, so the component now costs 30 x 8 + 50 x 10.
        $this->assertSame(740.0, $costing->part(110)['build']);
        $this->assertSame(BuildCosting::BUILD, $costing->part(110)['choice']);

        // Nothing makes the mineral, so asking to build it changes nothing.
        $this->assertSame(BuildCosting::BUY, $costing->part(300)['choice']);
        $this->assertFalse($costing->part(300)['forced']);
    }

    public function test_component_me_lowers_the_build_cost_but_not_a_reactions(): void
    {
        $costing = self::costing([110 => 10000.0] + self::PRICES, ['component_me' => 10]);

        $this->assertSame(5.0, $costing->part(200)['build']);
        // 27 reaction product at 5 and 45 mineral at 10.
        $this->assertEqualsWithDelta(585.0, $costing->part(110)['build'], 1e-9);
    }

    public function test_per_unit_of_the_root(): void
    {
        $costing = self::costing();

        // The component bought at 600, 30 reaction product at 5, 100 mineral at 10.
        $this->assertSame(1750.0, $costing->perUnit(self::recipe(1000, IndustryActivity::MANUFACTURING), IndustryActivity::MANUFACTURING, 0));
    }

    public function test_the_planner_buys_what_costing_buys(): void
    {
        $costing = self::costing();
        $plan = self::plan(fn (int $type) => $costing->buys($type) ? null : (self::BUILDABLE[$type] ?? null));

        $steps = array_column($plan['steps'], 'type_id');
        sort($steps);
        $this->assertSame([100, 200], $steps);
        $this->assertContains(110, array_column($plan['materials'], 'type_id'));
    }

    public function test_the_ledger_values_a_build(): void
    {
        $plan = self::plan(fn (int $type) => self::BUILDABLE[$type] ?? null);
        $ledger = CostLedger::of($plan, self::PRICES, self::PRICES, 3000.0, [
            'sales' => 7.5, 'broker' => 3.0, 'buy_orders' => false, 'sell_order' => true,
        ]);

        // 150 mineral at 10 and 100 moon material at 5.
        $this->assertSame(2000.0, $ledger['materials']);
        // The reaction makes 100 where 60 are needed: 40 spare at 8.
        $this->assertSame(320.0, $ledger['spare']);
        $this->assertSame(1680.0, $ledger['cost']);
        $this->assertSame(225.0, $ledger['sales_tax']);
        $this->assertSame(90.0, $ledger['sell_fee']);
        $this->assertSame(2685.0, $ledger['net']);
        $this->assertSame(1005.0, $ledger['profit']);
        $this->assertEqualsWithDelta(1680 / 0.895, $ledger['break_even'], 1e-6);
        // An hour, ten minutes and three hours of jobs.
        $this->assertEqualsWithDelta(15000 / 86400, $ledger['slot_days'], 1e-9);
        $this->assertEqualsWithDelta(1005 / (15000 / 86400), $ledger['profit_per_slot_day'], 1e-6);
        $this->assertTrue($ledger['complete']);
    }

    public function test_buy_orders_pay_the_broker_fee_and_an_unknown_fee_shows(): void
    {
        $plan = self::plan(fn (int $type) => self::BUILDABLE[$type] ?? null);

        $known = CostLedger::of($plan, self::PRICES, self::PRICES, 3000.0, ['sales' => 3.375, 'broker' => 2.0, 'buy_orders' => true, 'sell_order' => false]);
        $this->assertSame(40.0, $known['buy_fee']);
        $this->assertSame(0.0, $known['sell_fee']);
        $this->assertSame(1720.0, $known['cost']);

        $unknown = CostLedger::of($plan, self::PRICES, self::PRICES, 3000.0, ['sales' => 3.375, 'broker' => null, 'buy_orders' => true, 'sell_order' => true]);
        $this->assertNull($unknown['buy_fee']);
        $this->assertNull($unknown['sell_fee']);
        $this->assertNull($unknown['net']);
        $this->assertNull($unknown['profit']);
        $this->assertNull($unknown['break_even']);
        $this->assertFalse($unknown['complete']);
    }

    public function test_an_unpriced_material_is_left_out_and_named(): void
    {
        $plan = self::plan(fn (int $type) => self::BUILDABLE[$type] ?? null);
        $prices = self::PRICES;
        unset($prices[400]);

        $ledger = CostLedger::of($plan, $prices, $prices, null, ['sales' => 7.5, 'broker' => 3.0, 'buy_orders' => false, 'sell_order' => true]);

        $this->assertSame(1500.0, $ledger['materials']);
        $this->assertSame(['Type 400'], $ledger['unpriced']);
        $this->assertFalse($ledger['complete']);
        $this->assertNull($ledger['gross']);
        $this->assertNull($ledger['profit']);
    }

    /** What isn't priced can't read as free, or the build looks better for it. */
    public function test_there_is_no_profit_while_part_of_the_cost_is_unknown(): void
    {
        $plan = self::plan(fn (int $type) => self::BUILDABLE[$type] ?? null);
        $npc = ['sales' => 7.5, 'broker' => 3.0, 'buy_orders' => false, 'sell_order' => true];
        $prices = self::PRICES;
        unset($prices[400]);

        $partial = CostLedger::of($plan, $prices, $prices, 3000.0, $npc);
        $this->assertGreaterThan(0, $partial['cost']);
        foreach (['profit', 'margin', 'break_even', 'cost_per_unit', 'profit_per_slot_day'] as $key) {
            $this->assertNull($partial[$key], $key);
            $this->assertNotNull(CostLedger::of($plan, self::PRICES, self::PRICES, 3000.0, $npc)[$key], $key);
        }

        // A structure's broker fee nobody entered is just as unknown.
        $structure = CostLedger::of($plan, self::PRICES, self::PRICES, 3000.0, ['sales' => 7.5, 'broker' => null, 'buy_orders' => true, 'sell_order' => false]);
        $this->assertFalse($structure['complete']);
        $this->assertNull($structure['profit']);
        $this->assertNull($structure['break_even']);
    }

    public function test_cash_counts_only_what_is_missing(): void
    {
        $plan = self::plan(fn (int $type) => self::BUILDABLE[$type] ?? null);
        foreach ($plan['materials'] as &$m) {
            $m['missing'] = $m['type_id'] === 300 ? 50 : 0;
        }
        unset($m);

        $this->assertSame(['isk' => 500.0, 'unpriced' => 0], CostLedger::cash($plan, self::PRICES, ['broker' => 2.0, 'buy_orders' => false]));
        $this->assertSame(['isk' => 510.0, 'unpriced' => 0], CostLedger::cash($plan, self::PRICES, ['broker' => 2.0, 'buy_orders' => true]));
    }
}
