<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\SecurityBand;
use IndustryManager\Helpers\StructureBonus;
use PHPUnit\Framework\TestCase;

class StructureBonusTest extends TestCase
{
    private const RAITARU_MATERIAL = ['kind' => 'multiplier', 'value' => 0.99, 'high_sec' => null, 'low_sec' => null, 'null_sec' => null];
    private const ENGINEERING_RIG = ['kind' => 'percent', 'value' => -2.0, 'high_sec' => 1.0, 'low_sec' => 1.9, 'null_sec' => 2.1];
    private const THUKKER_RIG = ['kind' => 'percent', 'value' => -2.4, 'high_sec' => 0.1, 'low_sec' => 1.9, 'null_sec' => 0.1];
    private const OUTPOST_RIG = ['kind' => 'percent', 'value' => -5.0, 'high_sec' => null, 'low_sec' => null, 'null_sec' => null];

    public function test_a_structure_saves_the_same_everywhere(): void
    {
        foreach ([SecurityBand::HIGH, SecurityBand::LOW, SecurityBand::NULL, null] as $band) {
            $this->assertSame(0.99, StructureBonus::modifier(self::RAITARU_MATERIAL, $band));
            $this->assertSame(1.0, StructureBonus::saving(self::RAITARU_MATERIAL, $band));
        }
    }

    public function test_an_engineering_rig_is_worth_more_the_lower_the_security(): void
    {
        $this->assertSame(2.0, StructureBonus::saving(self::ENGINEERING_RIG, SecurityBand::HIGH));
        $this->assertSame(3.8, StructureBonus::saving(self::ENGINEERING_RIG, SecurityBand::LOW));
        $this->assertSame(4.2, StructureBonus::saving(self::ENGINEERING_RIG, SecurityBand::NULL));
        $this->assertEqualsWithDelta(0.962, StructureBonus::modifier(self::ENGINEERING_RIG, SecurityBand::LOW), 1e-9);
    }

    public function test_a_thukker_rig_pays_off_in_low_sec_only(): void
    {
        $this->assertSame(0.24, StructureBonus::saving(self::THUKKER_RIG, SecurityBand::HIGH));
        $this->assertSame(4.56, StructureBonus::saving(self::THUKKER_RIG, SecurityBand::LOW));
        $this->assertSame(0.24, StructureBonus::saving(self::THUKKER_RIG, SecurityBand::NULL));
    }

    /** Guessing a band would show a saving the structure may not get. */
    public function test_a_rig_that_scales_has_no_value_where_the_security_is_unknown(): void
    {
        $this->assertNull(StructureBonus::modifier(self::ENGINEERING_RIG, null));
        $this->assertNull(StructureBonus::saving(self::ENGINEERING_RIG, null));
    }

    public function test_a_rig_that_does_not_scale_is_worth_its_value_everywhere(): void
    {
        $this->assertSame(5.0, StructureBonus::saving(self::OUTPOST_RIG, null));
        $this->assertSame(5.0, StructureBonus::saving(self::OUTPOST_RIG, SecurityBand::NULL));
    }

    /** Rows come back from the database as objects. */
    public function test_a_row_from_the_database_works_the_same(): void
    {
        $this->assertSame(3.8, StructureBonus::saving((object) self::ENGINEERING_RIG, SecurityBand::LOW));
    }
}
