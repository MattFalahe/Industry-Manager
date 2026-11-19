<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\BlueprintRepository;
use IndustryManager\Services\ProductionCalculator;
use PHPUnit\Framework\TestCase;

class BlueprintPicksTest extends TestCase
{
    /** CCP's own rows for the products with more than one manufacturing blueprint. */
    public function test_a_product_is_built_from_its_published_blueprint(): void
    {
        $rows = [
            [21527, 21522, false], [21527, 21524, false], [21527, 21526, false], [21527, 21528, true], [21527, 21530, false],
            [22925, 22926, true], [22925, 22940, false], [22925, 22942, false],
            [23416, 22952, false], [23416, 23417, true],
            [37161, 37326, false], [37161, 44005, true],
        ];

        foreach ([$rows, array_reverse($rows)] as $order) {
            $picked = ProductionCalculator::pickBlueprints($order);
            ksort($picked);
            $this->assertSame([21527 => 21528, 22925 => 22926, 23416 => 23417, 37161 => 44005], $picked);
        }
    }

    public function test_without_a_published_one_the_lowest_id_wins_whatever_the_order(): void
    {
        $this->assertSame([1 => 10], ProductionCalculator::pickBlueprints([[1, 30, false], [1, 10, false], [1, 20, false]]));
        $this->assertSame([1 => 587], ProductionCalculator::pickBlueprints([[1, 587, true]]));
    }

    /** ESI marks an original -1 and a copy -2; a positive quantity is a stack of originals. */
    public function test_a_stack_counts_every_blueprint_in_it(): void
    {
        $this->assertSame(1, BlueprintRepository::units(-1));
        $this->assertSame(1, BlueprintRepository::units(-2));
        $this->assertSame(12, BlueprintRepository::units(12));
        $this->assertSame(1, BlueprintRepository::units(0));
    }
}
