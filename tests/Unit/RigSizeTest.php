<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Services\FacilityService;
use PHPUnit\Framework\TestCase;

class RigSizeTest extends TestCase
{
    private const RAITARU = 35825;
    private const AZBEL = 35826;
    private const MEDIUM_RIG = 37146;
    private const LARGE_RIG = 37166;
    private const SIZES = [self::RAITARU => 2, self::AZBEL => 3, self::MEDIUM_RIG => 2, self::LARGE_RIG => 3];

    public function test_a_rig_of_the_structures_own_size_fits(): void
    {
        $this->assertNull(FacilityService::wrongSize(self::RAITARU, [self::MEDIUM_RIG], self::SIZES));
        $this->assertNull(FacilityService::wrongSize(self::AZBEL, [self::LARGE_RIG], self::SIZES));
        $this->assertNull(FacilityService::wrongSize(self::RAITARU, [], self::SIZES));
    }

    public function test_the_first_rig_of_another_size_is_named(): void
    {
        $this->assertSame(self::LARGE_RIG, FacilityService::wrongSize(self::RAITARU, [self::MEDIUM_RIG, self::LARGE_RIG], self::SIZES));
        $this->assertSame(self::MEDIUM_RIG, FacilityService::wrongSize(self::AZBEL, [self::MEDIUM_RIG], self::SIZES));
    }

    public function test_a_size_that_is_not_known_refuses_nothing(): void
    {
        $this->assertNull(FacilityService::wrongSize(self::RAITARU, [self::LARGE_RIG], [self::RAITARU => 2]));
        $this->assertNull(FacilityService::wrongSize(self::RAITARU, [self::LARGE_RIG], [self::LARGE_RIG => 3]));
    }
}
