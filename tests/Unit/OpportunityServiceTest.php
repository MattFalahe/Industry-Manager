<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\Decryptor;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\IndustrySkill;
use IndustryManager\Services\BuildCosting;
use IndustryManager\Services\BuildTools;
use IndustryManager\Services\InventionCosting;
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
        ], 'skills' => [['skill_id' => 3397, 'name' => 'Advanced Medium Ship Construction', 'level' => 1]]],
        2000 => ['product_type_id' => 200, 'product_quantity' => 1, 'time' => 600, 'materials' => [
            ['type_id' => 300, 'name' => 'Mineral', 'base_quantity' => 5],
        ]],
        3000 => ['product_type_id' => 110, 'product_quantity' => 10, 'time' => 3600, 'materials' => [
            ['type_id' => 400, 'name' => 'Other mineral', 'base_quantity' => 10],
        ]],
    ];

    /** Every layer load() was asked for, to see that recipes are read together. */
    private function tools(array $levels = []): BuildTools
    {
        return new class(self::RECIPES, $levels) extends BuildTools {
            public array $loads = [];

            public function __construct(private array $recipes, private array $skills)
            {
            }

            public function load(array $wanted): void
            {
                $this->loads[] = array_column($wanted, 0);
            }

            public function skillTime(int $activity, array $recipe): float
            {
                return IndustrySkill::timeMultiplier($activity, $this->skills, $recipe['skills'] ?? []);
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

    /** One type as BlueprintRepository::groupByType gives it. */
    private static function owned(int $type, string $name, ?array $original, array $copies = []): array
    {
        return [
            'type_id' => $type,
            'type_name' => $name,
            'original' => $original !== null ? ['me' => $original[0], 'te' => $original[1]] : null,
            'copies' => array_map(fn ($c) => ['me' => $c[0], 'te' => $c[1], 'runs' => $c[2]], $copies),
        ];
    }

    private function rank(BuildTools $tools, array $owned, array $prices, array $with = []): array
    {
        return (new OpportunityService($tools))->rank($owned, $with + [
            'costing' => $this->costing($tools, $prices),
            'sell' => fn (int $t) => [100 => 3000.0, 110 => 50.0][$t] ?? null,
            'orders' => fn (int $t) => 20,
            'listed' => fn (int $t) => 1000000,
            'keep' => 0.9,
            'invention' => new InventionCosting(['products' => [], 'sources' => []], [], fn () => null),
            'seeded' => fn (int $bp) => true,
            'minimum_orders' => 5,
        ]);
    }

    public function test_it_finds_every_type_down_the_chain(): void
    {
        $tools = $this->tools();
        $types = (new OpportunityService($tools))->typesFor([1000, 3000, 9999]);
        sort($types);

        $this->assertSame([100, 110, 200, 300, 400], $types);
        $this->assertSame([[1000, 3000, 9999], [2000]], $tools->loads);
    }

    public function test_it_ranks_by_profit_a_day_and_holds_back_thin_markets(): void
    {
        $orders = [100 => 20, 110 => 2];
        $result = $this->rank($this->tools(), [
            self::owned(1000, 'Ship Blueprint', [0, 0]),
            self::owned(3000, 'Ammo Blueprint', null, [[0, 0, 1000]]),
        ], [300 => 10.0, 200 => 80.0, 400 => 1.0], ['orders' => fn (int $t) => $orders[$t] ?? null]);

        $this->assertCount(1, $result['ranked']);
        $ship = $result['ranked'][0];
        // The component builds for 50, cheaper than its 80 price: 10 x 50 + 100 x 10.
        $this->assertSame(1500.0, $ship['cost']);
        $this->assertEqualsWithDelta(2700 - 1500, $ship['profit'], 1e-9);
        $this->assertEqualsWithDelta(80.0, $ship['roi'], 1e-9);
        $this->assertEqualsWithDelta(1200 * 86400 / 36000, $ship['per_day'], 1e-9);
        $this->assertTrue($ship['bpo']);
        $this->assertNull($ship['limit']);

        // Two sell orders is under the floor of five.
        $this->assertCount(1, $result['thin']);
        $this->assertSame('Ammo Blueprint', $result['thin'][0]['blueprint']);
        $this->assertFalse($result['thin'][0]['bpo']);
        $this->assertEqualsWithDelta((45 - 1) * 10 * 86400 / 3600, $result['thin'][0]['per_day'], 1e-9);
    }

    public function test_me_te_and_the_skills_the_blueprint_asks_for_count(): void
    {
        $levels = [IndustrySkill::INDUSTRY => 5, 3397 => 4];
        $tools = $this->tools($levels);
        $ship = $this->rank($tools, [self::owned(1000, 'Ship Blueprint', [10, 20])], [300 => 10.0, 200 => 80.0])['ranked'][0];

        // ME 10 on the ship only: 9 components and 90 minerals.
        $this->assertSame(9 * 50.0 + 90 * 10.0, $ship['cost']);
        $this->assertEqualsWithDelta(36000 * 0.8 * 0.8 * 0.96, $ship['seconds'], 1e-9);
    }

    /** A copy with one run left makes one ship, however fast the slot is. */
    public function test_a_day_counts_no_more_than_the_copies_have_left(): void
    {
        $one = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', null, [[0, 0, 1]])], [300 => 10.0, 200 => 80.0])['ranked'][0];
        $this->assertSame(1, $one['units_a_day']);
        $this->assertSame('copy', $one['limit']);
        $this->assertEqualsWithDelta(1200, $one['per_day'], 1e-9);
        $this->assertSame(1, $one['runs_left']);

        $many = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', null, [[0, 0, 50]])], [300 => 10.0, 200 => 80.0])['ranked'][0];
        $this->assertEqualsWithDelta(2.4, $many['units_a_day'], 1e-9);
        $this->assertNull($many['limit']);
    }

    public function test_a_day_counts_no_more_than_the_market_holds(): void
    {
        $ship = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', [0, 0])], [300 => 10.0, 200 => 80.0], ['listed' => fn () => 2])['ranked'][0];

        $this->assertSame(2, $ship['units_a_day']);
        $this->assertSame('market', $ship['limit']);
        $this->assertEqualsWithDelta(2400, $ship['per_day'], 1e-9);
    }

    /** The best copy may have a run left where a worse one has hundreds. */
    public function test_a_type_shows_as_whichever_blueprint_earns_most(): void
    {
        $copies = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', null, [[10, 20, 1], [0, 0, 50]])], [300 => 10.0, 200 => 80.0])['ranked'];
        $this->assertCount(1, $copies);
        $this->assertSame([0, 0, 50], [$copies[0]['me'], $copies[0]['te'], $copies[0]['runs_left']]);

        $original = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', [10, 20], [[0, 0, 50]])], [300 => 10.0, 200 => 80.0])['ranked'][0];
        $this->assertTrue($original['bpo']);
        $this->assertSame(10, $original['me']);
    }

    public function test_an_invented_copy_carries_its_share_of_the_invention(): void
    {
        // One datacore a try at 50, a 50% chance, ten runs a copy: 10 a ship.
        $map = [
            'products' => [1000 => [['source' => 999, 'chance' => 0.5, 'runs' => 10]]],
            'sources' => [999 => ['relic' => false, 'datacores' => [['type_id' => 500, 'quantity' => 1]], 'skills' => []]],
        ];
        $invention = fn (array $prices) => ['invention' => new InventionCosting($map, [], fn (int $t) => $prices[$t] ?? null)];
        $owned = [self::owned(1000, 'Ship Blueprint', null, [[Decryptor::BASE_ME, Decryptor::BASE_TE, 10]])];
        $prices = [300 => 10.0, 200 => 80.0];

        $bare = $this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', [Decryptor::BASE_ME, Decryptor::BASE_TE])], $prices)['ranked'][0];
        $ship = $this->rank($this->tools(), $owned, $prices, $invention([500 => 50.0]))['ranked'][0];
        $this->assertSame(OpportunityService::INVENTED, $ship['origin']);
        $this->assertEqualsWithDelta(10.0, $ship['invention'], 1e-9);
        $this->assertEqualsWithDelta($bare['cost'] + 10.0, $ship['cost'], 1e-9);

        // Without a datacore price the cost isn't known, so there's nothing to rank.
        $this->assertCount(1, $this->rank($this->tools(), $owned, $prices, $invention([]))['unpriced']);
        $this->assertSame([[1000, 2, 4]], OpportunityService::inventedCopies($owned));
        $this->assertSame([], OpportunityService::inventedCopies([self::owned(1000, 'Ship Blueprint', [10, 20], [[0, 0, 5]])]));
    }

    public function test_a_copy_nothing_sells_or_invents_is_marked(): void
    {
        $copy = [self::owned(1000, 'Ship Blueprint', null, [[0, 0, 5]])];
        $prices = [300 => 10.0, 200 => 80.0];

        $this->assertSame(OpportunityService::COST_UNKNOWN, $this->rank($this->tools(), $copy, $prices, ['seeded' => fn () => false])['ranked'][0]['origin']);
        $this->assertSame(OpportunityService::COPIED, $this->rank($this->tools(), $copy, $prices)['ranked'][0]['origin']);
        $this->assertNull($this->rank($this->tools(), [self::owned(1000, 'Ship Blueprint', [0, 0])], $prices, ['seeded' => fn () => false])['ranked'][0]['origin']);
    }

    public function test_without_a_price_it_is_not_ranked(): void
    {
        $owned = [self::owned(1000, 'Ship Blueprint', [0, 0])];

        $noMineral = $this->rank($this->tools(), $owned, [200 => 80.0]);
        $this->assertSame([], $noMineral['ranked']);
        $this->assertCount(1, $noMineral['unpriced']);

        $noTaxes = $this->rank($this->tools(), $owned, [300 => 10.0], ['keep' => null]);
        $this->assertCount(1, $noTaxes['unpriced']);
    }
}
