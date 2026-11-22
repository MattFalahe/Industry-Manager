<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryActivity;
use IndustryManager\Sde\SdeRows;
use IndustryManager\Tests\Support\ExportFixture;
use PHPUnit\Framework\TestCase;

class SdeRowsTest extends TestCase
{
    private static function record(string $dataset, int $key): array
    {
        foreach (ExportFixture::datasets()[$dataset] as $record) {
            if ($record['_key'] === $key) {
                return $record;
            }
        }

        throw new \LogicException("No $dataset $key in the fixture");
    }

    public function test_a_localised_name_is_read_in_english(): void
    {
        $this->assertSame('Tritanium', SdeRows::name(['de' => 'Tritanium (de)', 'en' => 'Tritanium']));
    }

    /** industryTargetFilters names its filters with a plain string. */
    public function test_a_plain_name_is_used_as_it_is(): void
    {
        $this->assertSame('Drones/Fighters', SdeRows::name('Drones/Fighters'));
    }

    public function test_a_name_with_no_english_takes_the_first_language_there_is(): void
    {
        $this->assertSame('Tritanium (de)', SdeRows::name(['de' => 'Tritanium (de)']));
        $this->assertSame('', SdeRows::name(null));
        $this->assertSame('', SdeRows::name([]));
    }

    /** The column holds 255 characters, not bytes, so a name is cut by characters. */
    public function test_a_long_name_is_cut_to_what_the_column_holds(): void
    {
        $long = str_repeat('é', 300);

        $this->assertSame(255, mb_strlen(SdeRows::name(['en' => $long])));
        $this->assertTrue(SdeRows::nameTooLong(['en' => $long]));
        $this->assertFalse(SdeRows::nameTooLong(['en' => str_repeat('é', 255)]));
    }

    public function test_a_type_takes_its_category_from_its_group(): void
    {
        $row = SdeRows::type(self::record('types', 35825), [1404 => 65]);

        $this->assertSame([
            'type_id' => 35825,
            'group_id' => 1404,
            'category_id' => 65,
            'name' => 'Raitaru',
            'market_group_id' => 2324,
            'meta_group_id' => null,
            'published' => true,
            'volume' => 8000.0,
            'packaged_volume' => 8000.0,
            'portion_size' => 1,
        ], $row);
    }

    public function test_a_ship_keeps_its_packaged_volume_beside_its_assembled_one(): void
    {
        $row = SdeRows::type(self::record('types', 621), [26 => 6]);

        $this->assertSame(92000.0, $row['volume']);
        $this->assertSame(10000.0, $row['packaged_volume']);
    }

    public function test_a_type_ccp_gives_no_packaged_volume_has_none(): void
    {
        $record = self::record('types', 35825);
        unset($record['packagedVolume']);

        $this->assertNull(SdeRows::type($record, [1404 => 65])['packaged_volume']);
    }

    public function test_a_type_in_a_group_ccp_does_not_list_has_no_category(): void
    {
        $this->assertNull(SdeRows::type(self::record('types', 35825), [])['category_id']);
    }

    public function test_a_blueprint_becomes_a_row_per_activity_material_product_and_skill(): void
    {
        $rows = SdeRows::blueprint(self::record('blueprints', 687));

        $this->assertSame(['blueprint_type_id' => 687, 'max_production_limit' => 10], $rows['blueprint']);
        $this->assertEqualsCanonicalizing(
            [IndustryActivity::COPYING, IndustryActivity::INVENTION, IndustryActivity::MANUFACTURING, IndustryActivity::RESEARCH_ME, IndustryActivity::RESEARCH_TE],
            array_column($rows['activities'], 'activity_id')
        );
        $this->assertCount(4, $rows['materials']);
        $this->assertCount(2, $rows['products']);
        $this->assertCount(4, $rows['skills']);
        $this->assertSame(0, $rows['duplicates']);
        $this->assertSame([], $rows['unknown_activities']);
    }

    /** research_material is ME research (4), research_time is TE research (3): easy to swap. */
    public function test_research_activities_keep_their_own_ids(): void
    {
        $times = [];
        foreach (SdeRows::blueprint(self::record('blueprints', 687))['activities'] as $a) {
            $times[$a['activity_id']] = $a['time'];
        }

        $this->assertSame(4200, $times[IndustryActivity::RESEARCH_ME]);
        $this->assertSame(4200, $times[IndustryActivity::RESEARCH_TE]);
        $this->assertSame(12000, $times[IndustryActivity::MANUFACTURING]);
    }

    public function test_only_invention_products_carry_a_probability(): void
    {
        $products = [];
        foreach (SdeRows::blueprint(self::record('blueprints', 687))['products'] as $p) {
            $products[$p['activity_id']] = $p;
        }

        $this->assertSame(0.26, $products[IndustryActivity::INVENTION]['probability']);
        $this->assertSame(11994, $products[IndustryActivity::INVENTION]['product_type_id']);
        $this->assertNull($products[IndustryActivity::MANUFACTURING]['probability']);
    }

    /** CCP repeats a few skills within one activity, and the table keys on them. */
    public function test_an_entry_repeated_within_an_activity_keeps_its_first(): void
    {
        $record = self::record('blueprints', 687);
        $record['activities']['manufacturing']['skills'][] = ['level' => 5, 'typeID' => 3380];
        $record['activities']['manufacturing']['materials'][] = ['quantity' => 1, 'typeID' => 34];

        $rows = SdeRows::blueprint($record);
        $skills = array_values(array_filter($rows['skills'], fn ($s) => $s['skill_type_id'] === 3380));

        $this->assertSame(2, $rows['duplicates']);
        $this->assertCount(1, $skills);
        $this->assertSame(1, $skills[0]['level']);
        $this->assertCount(4, $rows['materials']);
    }

    public function test_an_activity_it_does_not_know_is_reported_and_left_out(): void
    {
        $record = self::record('blueprints', 687);
        $record['activities']['reverse_engineering'] = ['time' => 60];

        $rows = SdeRows::blueprint($record);

        $this->assertSame(['reverse_engineering'], $rows['unknown_activities']);
        $this->assertCount(5, $rows['activities']);
    }

    public function test_a_schematic_marks_its_inputs(): void
    {
        $rows = SdeRows::schematic(self::record('planetSchematics', 65));

        $this->assertSame(['schematic_id' => 65, 'name' => 'Superconductors', 'cycle_time' => 3600], $rows['schematic']);
        $inputs = [];
        foreach ($rows['types'] as $t) {
            $inputs[$t['type_id']] = $t['is_input'];
        }
        $this->assertSame([2389 => true, 3645 => true, 9838 => false], $inputs);
    }

    public function test_a_filter_lists_its_categories_and_groups_once_each(): void
    {
        $record = self::record('industryTargetFilters', 2);
        $record['groupIDs'][] = 12;

        $rows = SdeRows::filter($record);

        $this->assertSame(['filter_id' => 2, 'name' => 'Equipment'], $rows['filter']);
        $this->assertCount(3, array_filter($rows['targets'], fn ($t) => $t['target_kind'] === 'category'));
        $this->assertCount(4, array_filter($rows['targets'], fn ($t) => $t['target_kind'] === 'group'));
    }

    public function test_a_structure_lists_each_bonus_it_gives_for_everything(): void
    {
        $rows = SdeRows::modifierSources(self::record('industryModifierSources', 35825));

        $this->assertCount(5, $rows);
        $this->assertSame([0], array_values(array_unique(array_column($rows, 'filter_id'))));
        $this->assertContains(
            ['source_type_id' => 35825, 'activity_id' => IndustryActivity::MANUFACTURING, 'bonus' => 'material', 'filter_id' => 0, 'attribute_id' => 2600],
            $rows
        );
    }

    public function test_a_rig_names_the_filter_it_applies_to(): void
    {
        $this->assertSame(
            [['source_type_id' => 43920, 'activity_id' => IndustryActivity::MANUFACTURING, 'bonus' => 'material', 'filter_id' => 2, 'attribute_id' => 2538]],
            SdeRows::modifierSources(self::record('industryModifierSources', 43920))
        );
    }

    /** industryModifierSources spells research researchMaterial, not research_material. */
    public function test_modifier_sources_read_ccps_spelling_of_research(): void
    {
        $rows = SdeRows::modifierSources([
            '_key' => 35825,
            'researchMaterial' => ['time' => [['dogmaAttributeID' => 2602]]],
            'research_material' => ['time' => [['dogmaAttributeID' => 1]]],
            'manufacturing' => ['quality' => [['dogmaAttributeID' => 2]]],
        ]);

        $this->assertSame([['source_type_id' => 35825, 'activity_id' => IndustryActivity::RESEARCH_ME, 'bonus' => 'time', 'filter_id' => 0, 'attribute_id' => 2602]], $rows);
    }
}
