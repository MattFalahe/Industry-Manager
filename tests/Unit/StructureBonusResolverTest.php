<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Sde\StructureBonusResolver;
use PHPUnit\Framework\TestCase;

/** Values are CCP's, from build 3714173. */
class StructureBonusResolverTest extends TestCase
{
    private const DEFAULTS = [2355 => 1.0, 2356 => 1.0, 2357 => 1.0, 2358 => 0.0, 2538 => 1.0, 2594 => 0.0];

    /** The two effects every engineering material rig carries. */
    private const EFFECTS = [
        2663 => [],
        6805 => [['modifiedAttributeID' => 2538, 'modifyingAttributeID' => 2594, 'operation' => 6]],
        6842 => [
            ['modifiedAttributeID' => 2595, 'modifyingAttributeID' => 2358, 'operation' => 4],
            ['modifiedAttributeID' => 2594, 'modifyingAttributeID' => 2358, 'operation' => 4],
        ],
    ];

    private static function modifier(int $source, int $attribute): array
    {
        return ['source_type_id' => $source, 'activity_id' => 1, 'bonus' => 'material', 'filter_id' => 0, 'attribute_id' => $attribute];
    }

    private static function rig(array $attributes, array $effects = [2663, 6805, 6842]): array
    {
        return [43920 => ['attributes' => $attributes, 'effects' => $effects]];
    }

    public function test_a_structure_carries_its_multiplier_itself(): void
    {
        $result = StructureBonusResolver::resolve(
            [self::modifier(35825, 2600)],
            [35825 => ['attributes' => [2600 => 0.99], 'effects' => []]],
            [],
            self::DEFAULTS
        );

        $this->assertSame([], $result['unresolved']);
        $row = $result['rows'][0];
        $this->assertSame('multiplier', $row['kind']);
        $this->assertSame(0.99, $row['value']);
        $this->assertSame(2600, $row['value_attribute_id']);
        $this->assertNull($row['high_sec']);
    }

    public function test_an_engineering_rig_is_traced_through_its_effect_to_a_percent_that_scales_with_security(): void
    {
        $result = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2355 => 1.0, 2356 => 1.9, 2357 => 2.1, 2358 => 1.0, 2594 => -2.0]),
            self::EFFECTS,
            self::DEFAULTS
        );

        $row = $result['rows'][0];
        $this->assertSame('percent', $row['kind']);
        $this->assertSame(-2.0, $row['value']);
        $this->assertSame(2594, $row['value_attribute_id']);
        $this->assertSame([1.0, 1.9, 2.1], [$row['high_sec'], $row['low_sec'], $row['null_sec']]);
    }

    /** Thukker rigs pay off in low-sec only; a fixed engineering scale would get them wrong. */
    public function test_each_rig_scales_by_its_own_security_attributes(): void
    {
        $row = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2355 => 0.1, 2356 => 1.9, 2357 => 0.1, 2594 => -2.4]),
            self::EFFECTS,
            self::DEFAULTS
        )['rows'][0];

        $this->assertSame([0.1, 1.9, 0.1], [$row['high_sec'], $row['low_sec'], $row['null_sec']]);
    }

    /** Reaction rigs leave hi-sec and low-sec out, as dogma does with a default. */
    public function test_a_security_attribute_the_rig_leaves_out_takes_its_default(): void
    {
        $row = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2357 => 1.1, 2594 => -2.0]),
            self::EFFECTS,
            self::DEFAULTS
        )['rows'][0];

        $this->assertSame([1.0, 1.0, 1.1], [$row['high_sec'], $row['low_sec'], $row['null_sec']]);
    }

    /** Upwell outpost rigs have no security effect: the same everywhere. */
    public function test_a_rig_with_no_security_effect_does_not_scale(): void
    {
        $row = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2594 => -2.0], [6805]),
            self::EFFECTS,
            self::DEFAULTS
        )['rows'][0];

        $this->assertSame('percent', $row['kind']);
        $this->assertSame([null, null, null], [$row['high_sec'], $row['low_sec'], $row['null_sec']]);
    }

    public function test_a_rig_value_the_rig_leaves_out_takes_its_default(): void
    {
        $row = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2356 => 1.9]),
            self::EFFECTS,
            self::DEFAULTS
        )['rows'][0];

        $this->assertSame(0.0, $row['value']);
    }

    public function test_a_post_multiply_effect_gives_a_multiplier(): void
    {
        $row = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2594 => 0.9], [7000]),
            [7000 => [['modifiedAttributeID' => 2538, 'modifyingAttributeID' => 2594, 'operation' => 4]]],
            self::DEFAULTS
        )['rows'][0];

        $this->assertSame('multiplier', $row['kind']);
        $this->assertSame(0.9, $row['value']);
    }

    public function test_a_bonus_nothing_leads_to_is_left_unresolved_rather_than_guessed(): void
    {
        $noEffect = self::modifier(43920, 2538);
        $noValue = self::modifier(43921, 2538);
        $unknownSource = self::modifier(99999, 2538);

        $result = StructureBonusResolver::resolve(
            [$noEffect, $noValue, $unknownSource],
            self::rig([2594 => -2.0], [2663]) + [43921 => ['attributes' => [], 'effects' => [6805]]],
            self::EFFECTS,
            [2594 => null]
        );

        $this->assertSame([], $result['rows']);
        $this->assertSame([$noEffect, $noValue, $unknownSource], $result['unresolved']);
    }

    /** An add or a pre-assignment is not a bonus on the structure. */
    public function test_an_effect_with_another_operation_does_not_count(): void
    {
        $result = StructureBonusResolver::resolve(
            [self::modifier(43920, 2538)],
            self::rig([2594 => -2.0], [7000]),
            [7000 => [['modifiedAttributeID' => 2538, 'modifyingAttributeID' => 2594, 'operation' => 2]]],
            self::DEFAULTS
        );

        $this->assertSame([], $result['rows']);
        $this->assertCount(1, $result['unresolved']);
    }
}
