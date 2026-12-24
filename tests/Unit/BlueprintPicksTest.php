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

    /** ME 10 on one and TE 20 on another is not a 10/20 blueprint. */
    public function test_the_best_blueprint_is_one_blueprint(): void
    {
        $rows = [['me' => 9, 'te' => 20], ['me' => 10, 'te' => 0], ['me' => 10, 'te' => 8]];

        $this->assertSame(['me' => 10, 'te' => 8], BlueprintRepository::best($rows));
        $this->assertNull(BlueprintRepository::best([]));
    }

    public function test_copies_alike_pool_the_runs_they_have_left(): void
    {
        $copy = fn (int $me, int $te, int $runs, int $units = 1) => ['me' => $me, 'te' => $te, 'runs' => $runs, 'units' => $units];

        $this->assertSame(
            [['me' => 2, 'te' => 4, 'runs' => 23], ['me' => 4, 'te' => 14, 'runs' => 10]],
            BlueprintRepository::pool([$copy(2, 4, 3), $copy(4, 14, 10), $copy(2, 4, 10, 2)])
        );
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
