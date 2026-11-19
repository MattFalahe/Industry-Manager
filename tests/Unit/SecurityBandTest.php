<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\SecurityBand;
use PHPUnit\Framework\TestCase;

class SecurityBandTest extends TestCase
{
    /** CCP shows 0.45 as 0.5, so a system at 0.45 is high-sec. */
    public function test_high_sec_starts_where_the_game_rounds_up_to_point_five(): void
    {
        $this->assertSame(SecurityBand::HIGH, SecurityBand::of(0.45));
        $this->assertSame(SecurityBand::HIGH, SecurityBand::of(1.0));
        $this->assertSame(SecurityBand::LOW, SecurityBand::of(0.449));
    }

    /** Anything above 0.0 shows as at least 0.1, so it is low-sec. */
    public function test_low_sec_reaches_down_to_anything_above_zero(): void
    {
        $this->assertSame(SecurityBand::LOW, SecurityBand::of(0.0001));
        $this->assertSame(SecurityBand::NULL, SecurityBand::of(0.0));
        $this->assertSame(SecurityBand::NULL, SecurityBand::of(-0.99));
    }

    public function test_an_unknown_security_has_no_band(): void
    {
        $this->assertNull(SecurityBand::of(null));
        $this->assertSame('Unknown', SecurityBand::label(null));
    }

    public function test_every_band_has_a_label(): void
    {
        $this->assertSame('High-sec', SecurityBand::label(SecurityBand::HIGH));
        $this->assertSame('Low-sec', SecurityBand::label(SecurityBand::LOW));
        $this->assertSame('Null / WH', SecurityBand::label(SecurityBand::NULL));
    }
}
