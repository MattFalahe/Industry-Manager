<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\ReactionMatrix;
use PHPUnit\Framework\TestCase;

class ReactionMatrixTest extends TestCase
{
    /** A simple reaction: two moon materials and a fuel block into 200 units, in three hours. */
    private const RECIPE = [
        'time' => 10800,
        'product_type_id' => 500,
        'product_quantity' => 200,
        'materials' => [
            ['type_id' => 501, 'name' => 'Moon A', 'base_quantity' => 100],
            ['type_id' => 502, 'name' => 'Moon B', 'base_quantity' => 100],
            ['type_id' => 503, 'name' => 'Fuel Block', 'base_quantity' => 5],
        ],
    ];

    private const PRICES = [501 => 100.0, 502 => 200.0, 503 => 15000.0];

    public function test_a_cycle_at_a_plain_facility(): void
    {
        $c = ReactionMatrix::cycle(self::RECIPE, 1.0, 1.0, fn ($t) => self::PRICES[$t] ?? null, 500.0, 0.9);

        $this->assertSame(100000.0 - 100000.0 + 105000.0, $c['input_cost']);
        $this->assertSame(200 * 500 * 0.9, $c['output_value']);
        $this->assertSame(90000.0 - 105000.0, $c['profit']);
        $this->assertSame(10800.0, $c['seconds']);
        $this->assertEqualsWithDelta(-15000 * 8, $c['per_day'], 1e-6);
    }

    public function test_the_facility_and_skills_shorten_and_save(): void
    {
        // A rigged Tatara: 2.4% less material, and the time multiplier as given.
        $c = ReactionMatrix::cycle(self::RECIPE, 0.976, 0.6, fn ($t) => self::PRICES[$t] ?? null, 600.0, 0.9);

        $this->assertEqualsWithDelta(97.6, $c['inputs'][0]['quantity'], 1e-9);
        $this->assertEqualsWithDelta(4.88, $c['inputs'][2]['quantity'], 1e-9);
        $this->assertEqualsWithDelta(97.6 * 100 + 97.6 * 200 + 4.88 * 15000, $c['input_cost'], 1e-6);
        $this->assertEqualsWithDelta(6480.0, $c['seconds'], 1e-9);
        $this->assertEqualsWithDelta($c['profit'] * 86400 / 6480, $c['per_day'], 1e-6);
    }

    public function test_one_unpriced_input_leaves_the_cost_unknown(): void
    {
        $c = ReactionMatrix::cycle(self::RECIPE, 1.0, 1.0, fn ($t) => $t === 502 ? null : self::PRICES[$t], 500.0, 0.9);

        $this->assertNull($c['input_cost']);
        $this->assertNull($c['profit']);
        $this->assertNull($c['per_day']);
        $this->assertSame(1, $c['unpriced']);
    }

    public function test_alchemy_is_valued_as_what_it_refines_into(): void
    {
        $recipe = ['product_quantity' => 1] + self::RECIPE;
        // One unrefined unit refines into 73 of the product and 173 of a moon material.
        $refine = [
            ['type_id' => 601, 'name' => 'Refined', 'quantity' => 73.0],
            ['type_id' => 602, 'name' => 'Byproduct', 'quantity' => 173.0],
        ];
        $sell = [601 => 1000.0, 602 => 50.0];

        $c = ReactionMatrix::cycle($recipe, 1.0, 1.0, fn ($t) => self::PRICES[$t] ?? null, null, 0.9, $refine, 0.5, fn ($t) => $sell[$t] ?? null);

        $this->assertEqualsWithDelta((73 * 0.5 * 1000 + 173 * 0.5 * 50) * 0.9, $c['output_value'], 1e-6);
        $this->assertEqualsWithDelta(36.5, $c['refined'][0]['per_cycle'], 1e-9);

        // Without a price for one of them, the output has no value.
        $none = ReactionMatrix::cycle($recipe, 1.0, 1.0, fn ($t) => self::PRICES[$t] ?? null, 9999.0, 0.9, $refine, 0.5, fn ($t) => $t === 602 ? null : 1000.0);
        $this->assertNull($none['output_value']);
    }
}
