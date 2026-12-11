<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\FacilityBonus;
use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Helpers\SecurityBand;
use PHPUnit\Framework\TestCase;

class FacilityBonusTest extends TestCase
{
    private const SOTIYO = 35827;
    private const SHIP_RIG = 37150;
    private const SECOND_SHIP_RIG = 37151;
    private const SHIPS = 7;
    private const SHIP_CATEGORY = 6;
    private const FRIGATE_GROUP = 25;

    private static function row(int $source, string $bonus, string $kind, float $value, int $filter = 0, int $activity = IndustryActivity::MANUFACTURING): array
    {
        $scaled = $kind === 'percent';

        return [
            'source_type_id' => $source, 'activity_id' => $activity, 'bonus' => $bonus, 'filter_id' => $filter,
            'kind' => $kind, 'value' => $value,
            'high_sec' => $scaled ? 1.0 : null, 'low_sec' => $scaled ? 1.9 : null, 'null_sec' => $scaled ? 2.1 : null,
        ];
    }

    private static function rows(): array
    {
        return [
            self::row(self::SOTIYO, 'material', 'multiplier', 0.99),
            self::row(self::SOTIYO, 'time', 'multiplier', 0.70),
            self::row(self::SHIP_RIG, 'material', 'percent', -2.0, self::SHIPS),
            self::row(self::SHIP_RIG, 'time', 'percent', -20.0, self::SHIPS),
        ];
    }

    public function test_structure_and_rig_multiply_when_the_rig_covers_the_product(): void
    {
        $m = FacilityBonus::multipliers(self::rows(), [self::SHIPS => ['category' => [self::SHIP_CATEGORY]]], IndustryActivity::MANUFACTURING, self::FRIGATE_GROUP, self::SHIP_CATEGORY, SecurityBand::NULL);

        $this->assertEqualsWithDelta(0.99 * 0.958, $m['material'], 1e-9);
        $this->assertEqualsWithDelta(0.70 * 0.58, $m['time'], 1e-9);
        $this->assertSame(1.0, $m['cost']);
    }

    public function test_a_rig_for_something_else_leaves_only_the_structure(): void
    {
        $m = FacilityBonus::multipliers(self::rows(), [self::SHIPS => ['category' => [self::SHIP_CATEGORY]]], IndustryActivity::MANUFACTURING, 300, 7, SecurityBand::NULL);

        $this->assertSame(0.99, $m['material']);
        $this->assertSame(0.70, $m['time']);
    }

    public function test_another_activity_gets_nothing_from_manufacturing_rows(): void
    {
        $this->assertSame(FacilityBonus::NONE, FacilityBonus::multipliers(self::rows(), [], IndustryActivity::REACTIONS, null, null, SecurityBand::NULL));
    }

    public function test_rigs_scale_with_security_and_count_for_nothing_when_it_is_unknown(): void
    {
        $targets = [self::SHIPS => ['group' => [self::FRIGATE_GROUP]]];

        $high = FacilityBonus::multipliers(self::rows(), $targets, IndustryActivity::MANUFACTURING, self::FRIGATE_GROUP, null, SecurityBand::HIGH);
        $this->assertEqualsWithDelta(0.99 * 0.98, $high['material'], 1e-9);

        $unknown = FacilityBonus::multipliers(self::rows(), $targets, IndustryActivity::MANUFACTURING, self::FRIGATE_GROUP, null, null);
        $this->assertSame(0.99, $unknown['material']);
    }

    public function test_one_rig_never_stacks_with_itself_but_two_rigs_do(): void
    {
        $targets = [self::SHIPS => ['category' => [self::SHIP_CATEGORY]], 8 => ['group' => [self::FRIGATE_GROUP]]];
        $sameRigTwice = [
            self::row(self::SHIP_RIG, 'material', 'percent', -2.0, self::SHIPS),
            self::row(self::SHIP_RIG, 'material', 'percent', -2.0, 8),
        ];
        $this->assertEqualsWithDelta(0.98, FacilityBonus::multipliers($sameRigTwice, $targets, IndustryActivity::MANUFACTURING, self::FRIGATE_GROUP, self::SHIP_CATEGORY, SecurityBand::HIGH)['material'], 1e-9);

        $twoRigs = [
            self::row(self::SHIP_RIG, 'material', 'percent', -2.0, self::SHIPS),
            self::row(self::SECOND_SHIP_RIG, 'material', 'percent', -2.0, 8),
        ];
        $this->assertEqualsWithDelta(0.98 * 0.98, FacilityBonus::multipliers($twoRigs, $targets, IndustryActivity::MANUFACTURING, self::FRIGATE_GROUP, self::SHIP_CATEGORY, SecurityBand::HIGH)['material'], 1e-9);
    }

    public function test_a_filter_the_import_does_not_know_covers_nothing(): void
    {
        $this->assertTrue(FacilityBonus::covers(0, [], null, null));
        $this->assertFalse(FacilityBonus::covers(99, [], 25, 6));
    }
}
