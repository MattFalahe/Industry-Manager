<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\Decryptor;
use IndustryManager\Services\InventionMatrix;
use PHPUnit\Framework\TestCase;

class InventionMatrixTest extends TestCase
{
    /** A frigate's invention: Caldari Encryption Methods and two datacore skills. */
    private const SKILLS = [
        ['skill_id' => 21790, 'name' => 'Caldari Encryption Methods', 'level' => 1],
        ['skill_id' => 11433, 'name' => 'High Energy Physics', 'level' => 1],
        ['skill_id' => 11442, 'name' => 'Mechanical Engineering', 'level' => 1],
    ];

    public function test_skills_raise_the_chance_by_ccps_formula(): void
    {
        $this->assertSame(1.0, Decryptor::skillMultiplier(self::SKILLS, []));
        $this->assertEqualsWithDelta(1 + 5 / 40 + 10 / 30, Decryptor::skillMultiplier(self::SKILLS, [21790 => 5, 11433 => 5, 11442 => 5]), 1e-9);
        // Encryption Methods counts over 40, the datacore skills over 30.
        $this->assertEqualsWithDelta(1 + 4 / 40 + 3 / 30 + 2 / 30, Decryptor::skillMultiplier(self::SKILLS, [21790 => 4, 11433 => 3, 11442 => 2]), 1e-9);
        $this->assertEqualsWithDelta(Decryptor::SKILL_MULTIPLIER_AT_V, Decryptor::skillMultiplier(self::SKILLS, [21790 => 5, 11433 => 5, 11442 => 5]), 1e-4);
    }

    public function test_every_decryptor_has_its_type(): void
    {
        $ids = array_filter(array_column(Decryptor::LIST, 'type_id'));
        $this->assertCount(8, $ids);
        $this->assertCount(8, array_unique($ids));
        $this->assertNull(Decryptor::LIST[0]['type_id']);
    }

    private static function rows(array $opts = []): array
    {
        return InventionMatrix::rows(['base_probability' => 0.3, 'base_runs' => 10], $opts + [
            'skill' => 1.0,
            'datacores' => 300000.0,
            'decryptor_price' => [1 => 1000000.0, 2 => 600000.0, 3 => 100000.0, 4 => 1500000.0, 5 => 700000.0, 6 => 800000.0, 7 => 400000.0, 8 => 200000.0],
            'per_run' => 1,
            'build' => fn (int $me) => 10000000.0 * (1 - $me / 100),
            'price' => 12000000.0,
            'keep' => 0.9,
        ]);
    }

    public function test_without_a_decryptor(): void
    {
        $r = self::rows()[0];

        $this->assertEqualsWithDelta(0.3, $r['chance'], 1e-9);
        $this->assertSame(10, $r['runs']);
        $this->assertSame(Decryptor::BASE_ME, $r['me']);
        $this->assertSame(Decryptor::BASE_TE, $r['te']);
        $this->assertSame(300000.0, $r['attempt']);
        // 300k over a 30% chance, across 10 runs.
        $this->assertEqualsWithDelta(100000.0, $r['invent_per_unit'], 1e-6);
        $this->assertEqualsWithDelta(9800000.0, $r['build_per_unit'], 1e-6);
        $this->assertEqualsWithDelta(10800000 - 9900000.0, $r['profit_per_unit'], 1e-6);
        $this->assertEqualsWithDelta(900000.0 * 10, $r['profit_per_copy'], 1e-6);
    }

    public function test_a_decryptor_changes_chance_runs_and_me(): void
    {
        // Attainment: 1.8x the chance, 4 more runs, ME one lower.
        $r = self::rows()[2];

        $this->assertEqualsWithDelta(0.54, $r['chance'], 1e-9);
        $this->assertSame(14, $r['runs']);
        $this->assertSame(1, $r['me']);
        $this->assertSame(900000.0, $r['attempt']);
        $this->assertEqualsWithDelta(900000 / 0.54 / 14, $r['invent_per_unit'], 1e-6);
    }

    public function test_the_chance_never_passes_certain(): void
    {
        $this->assertSame(1.0, self::rows(['skill' => 3.0])[4]['chance']);
    }

    public function test_an_unpriced_decryptor_or_datacore_leaves_its_cost_unknown(): void
    {
        $rows = self::rows(['decryptor_price' => [1 => null]]);
        $this->assertNull($rows[1]['attempt']);
        $this->assertNull($rows[1]['profit_per_unit']);
        $this->assertNotNull($rows[0]['attempt']);

        $none = self::rows(['datacores' => null]);
        $this->assertNull($none[0]['attempt']);
        $this->assertNull($none[0]['total_per_unit']);
    }

    public function test_without_prices_only_the_odds_remain(): void
    {
        $r = self::rows(['datacores' => null, 'decryptor_price' => [], 'build' => fn () => null, 'price' => null, 'keep' => null])[6];

        $this->assertEqualsWithDelta(0.45, $r['chance'], 1e-9);
        $this->assertSame(13, $r['runs']);
        $this->assertNull($r['total_per_unit']);
        $this->assertNull($r['profit_per_unit']);
    }
}
