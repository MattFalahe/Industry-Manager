<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Services\BuildCosting;
use IndustryManager\Services\BuildTools;
use IndustryManager\Services\OpportunityService;
use PHPUnit\Framework\TestCase;

class OpportunityServiceTest extends TestCase
{
    /**
     * Blueprint 1000 makes ship 100 from a component 200 and mineral 300;
     * blueprint 2000 makes the component from 300. Blueprint 3000 makes 110
     * from mineral 400 alone.
     */
    private const RECIPES = [
        1000 => ['product_type_id' => 100, 'product_quantity' => 1, 'time' => 36000, 'materials' => [
            ['type_id' => 200, 'name' => 'Component', 'base_quantity' => 10],
            ['type_id' => 300, 'name' => 'Mineral', 'base_quantity' => 100],
        ]],
        2000 => ['product_type_id' => 200, 'product_quantity' => 1, 'time' => 600, 'materials' => [
            ['type_id' => 300, 'name' => 'Mineral', 'base_quantity' => 5],
        ]],
        3000 => ['product_type_id' => 110, 'product_quantity' => 10, 'time' => 3600, 'materials' => [
            ['type_id' => 400, 'name' => 'Other mineral', 'base_quantity' => 10],
        ]],
    ];

    private function tools(): BuildTools
    {
        return new class(self::RECIPES) extends BuildTools {
            public function __construct(private array $recipes)
            {
            }

            public function recipe(int $blueprint, int $activity): ?array
            {
                return $activity === IndustryActivity::MANUFACTURING ? ($this->recipes[$blueprint] ?? null) : null;
            }

            public function how(int $type): ?array
            {
                return $type === 200 ? [2000, IndustryActivity::MANUFACTURING] : null;
            }

            public function bonus(int $activity, array $recipe): array
            {
                return ['material' => 1.0, 'time' => 1.0];
            }
        };
    }

    private function costing(BuildTools $tools, array $prices): BuildCosting
    {
        return new BuildCosting(
            fn ($bp, $act) => $tools->recipe($bp, $act),
            fn ($type) => $tools->how($type),
            fn ($act, $recipe) => $tools->bonus($act, $recipe),
            fn ($type) => $prices[$type] ?? null,
            ['component_me' => 0]
        );
    }

    public function test_it_finds_every_type_down_the_chain(): void
    {
        $types = (new OpportunityService($this->tools()))->typesFor([1000, 3000, 9999]);
        sort($types);

        $this->assertSame([100, 110, 200, 300, 400], $types);
    }

    public function test_it_ranks_by_profit_a_day_and_holds_back_thin_markets(): void
    {
        $tools = $this->tools();
        $service = new OpportunityService($tools);
        $prices = [300 => 10.0, 200 => 80.0, 400 => 1.0];
        $sell = [100 => 3000.0, 110 => 50.0];
        $orders = [100 => 20, 110 => 2];
        $owned = [
            ['type_id' => 1000, 'type_name' => 'Ship Blueprint', 'best_me' => 0, 'best_te' => 0, 'bpo_count' => 1],
            ['type_id' => 3000, 'type_name' => 'Ammo Blueprint', 'best_me' => 0, 'best_te' => 0, 'bpo_count' => 0],
        ];

        $result = $service->rank($owned, $this->costing($tools, $prices), fn ($t) => $sell[$t] ?? null, fn ($t) => $orders[$t] ?? null, 0.9, 1.0, 5);

        $this->assertCount(1, $result['ranked']);
        $ship = $result['ranked'][0];
        // The component builds for 50, cheaper than its 80 price: 10 x 50 + 100 x 10.
        $this->assertSame(1500.0, $ship['cost']);
        $this->assertEqualsWithDelta(2700 - 1500, $ship['profit'], 1e-9);
        $this->assertEqualsWithDelta(80.0, $ship['roi'], 1e-9);
        $this->assertEqualsWithDelta(1200 * 86400 / 36000, $ship['per_day'], 1e-9);
        $this->assertTrue($ship['bpo']);

        // Two sell orders is under the floor of five.
        $this->assertCount(1, $result['thin']);
        $this->assertSame('Ammo Blueprint', $result['thin'][0]['blueprint']);
        $this->assertFalse($result['thin'][0]['bpo']);
        $this->assertEqualsWithDelta((45 - 1) * 10 * 86400 / 3600, $result['thin'][0]['per_day'], 1e-9);
    }

    public function test_me_te_and_skills_count(): void
    {
        $tools = $this->tools();
        $owned = [['type_id' => 1000, 'type_name' => 'Ship Blueprint', 'best_me' => 10, 'best_te' => 20, 'bpo_count' => 1]];
        $result = (new OpportunityService($tools))->rank($owned, $this->costing($tools, [300 => 10.0, 200 => 80.0]), fn () => 3000.0, fn () => 50, 0.9, 0.8, 5);
        $ship = $result['ranked'][0];

        // ME 10 on the ship only: 9 components and 90 minerals.
        $this->assertSame(9 * 50.0 + 90 * 10.0, $ship['cost']);
        $this->assertEqualsWithDelta(36000 * 0.8 * 0.8, $ship['seconds'], 1e-9);
    }

    public function test_without_a_price_it_is_not_ranked(): void
    {
        $tools = $this->tools();
        $owned = [['type_id' => 1000, 'type_name' => 'Ship Blueprint', 'best_me' => 0, 'best_te' => 0, 'bpo_count' => 1]];

        $noMineral = (new OpportunityService($tools))->rank($owned, $this->costing($tools, [200 => 80.0]), fn () => 3000.0, fn () => 50, 0.9, 1.0, 5);
        $this->assertSame([], $noMineral['ranked']);
        $this->assertCount(1, $noMineral['unpriced']);

        $noTaxes = (new OpportunityService($tools))->rank($owned, $this->costing($tools, [300 => 10.0]), fn () => 3000.0, fn () => 50, null, 1.0, 5);
        $this->assertCount(1, $noTaxes['unpriced']);
    }
}
