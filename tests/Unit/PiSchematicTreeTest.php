<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryData;
use IndustryManager\Services\PiSchematicService;
use PHPUnit\Framework\TestCase;

/**
 * The tree walked over CCP's real Superconductors chain, with the recipes
 * handed in instead of read from the database.
 */
class PiSchematicTreeTest extends TestCase
{
    private const SUPERCONDUCTORS = 9838;
    private const PLASMOIDS = 2389;
    private const WATER = 3645;
    private const SUSPENDED_PLASMA = 2308;
    private const AQUEOUS_LIQUIDS = 2268;

    protected function setUp(): void
    {
        $memo = new \ReflectionProperty(IndustryData::class, 'piInstalledMemo');
        $memo->setValue(null, true);
    }

    protected function tearDown(): void
    {
        IndustryData::flush();
    }

    private function service(): PiSchematicService
    {
        return new class extends PiSchematicService {
            public function recipeForOutput(int $outputTypeId): ?array
            {
                $entry = fn (int $id, string $name, int $qty, int $tier) => ['type_id' => $id, 'name' => $name, 'qty' => $qty, 'tier' => $tier];

                return [
                    9838 => [
                        'schematic_id' => 65, 'name' => 'Superconductors', 'cycle_time' => 3600,
                        'output' => $entry(9838, 'Superconductors', 5, 2),
                        'inputs' => [$entry(2389, 'Plasmoids', 40, 1), $entry(3645, 'Water', 40, 1)],
                    ],
                    2389 => [
                        'schematic_id' => 122, 'name' => 'Plasmoids', 'cycle_time' => 1800,
                        'output' => $entry(2389, 'Plasmoids', 20, 1),
                        'inputs' => [$entry(2308, 'Suspended Plasma', 3000, 0)],
                    ],
                    3645 => [
                        'schematic_id' => 121, 'name' => 'Water', 'cycle_time' => 1800,
                        'output' => $entry(3645, 'Water', 20, 1),
                        'inputs' => [$entry(2268, 'Aqueous Liquids', 3000, 0)],
                    ],
                ][$outputTypeId] ?? null;
            }
        };
    }

    /** @return array<int,array> base materials keyed by type */
    private static function base(array $tree): array
    {
        return array_column($tree['base_materials'], null, 'type_id');
    }

    public function test_a_hundred_superconductors_need_120000_of_each_raw_material(): void
    {
        $tree = $this->service()->tree(self::SUPERCONDUCTORS, 100);

        $this->assertSame(20, $tree['root']['cycles']);
        $base = self::base($tree);
        $this->assertSame(120000, $base[self::SUSPENDED_PLASMA]['quantity']);
        $this->assertSame(120000, $base[self::AQUEOUS_LIQUIDS]['quantity']);
    }

    /** Nothing makes a P0, so its tier can only come from the recipe that uses it. */
    public function test_raw_materials_carry_their_p0_tier_and_name(): void
    {
        $tree = $this->service()->tree(self::SUPERCONDUCTORS, 100);

        foreach (self::base($tree) as $material) {
            $this->assertSame(0, $material['tier'], $material['name']);
        }
        $this->assertSame('Suspended Plasma', self::base($tree)[self::SUSPENDED_PLASMA]['name']);

        $plasmoids = $tree['root']['children'][0];
        $this->assertSame(self::PLASMOIDS, $plasmoids['type_id']);
        $this->assertSame(1, $plasmoids['tier']);
        $this->assertSame(0, $plasmoids['children'][0]['tier']);
        $this->assertTrue($plasmoids['children'][0]['leaf']);
    }

    public function test_no_quantity_means_one_cycle(): void
    {
        $tree = $this->service()->tree(self::SUPERCONDUCTORS);

        $this->assertSame(5, $tree['root']['quantity']);
        $this->assertSame(1, $tree['root']['cycles']);
    }

    /** An unbounded quantity overflowed to a float halfway down and threw. */
    public function test_a_huge_quantity_is_capped_and_stays_whole(): void
    {
        $tree = $this->service()->tree(self::SUPERCONDUCTORS, PHP_INT_MAX);

        $this->assertSame(PiSchematicService::MAX_QUANTITY, $tree['root']['quantity']);
        $this->assertIsInt(self::base($tree)[self::AQUEOUS_LIQUIDS]['quantity']);
        $this->assertSame(1200000000000, self::base($tree)[self::AQUEOUS_LIQUIDS]['quantity']);
    }

    public function test_an_output_nothing_makes_has_no_tree(): void
    {
        $this->assertNull($this->service()->tree(self::AQUEOUS_LIQUIDS, 10));
    }
}
