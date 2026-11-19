<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryData;
use IndustryManager\Sde\SdeValidator;
use PHPUnit\Framework\TestCase;

class SdeValidatorTest extends TestCase
{
    /** What build 3714173 brought. */
    private const BUILD_3714173 = [
        IndustryData::TABLE_CATEGORIES => 48,
        IndustryData::TABLE_GROUPS => 1633,
        IndustryData::TABLE_TYPES => 53927,
        IndustryData::TABLE_BLUEPRINTS => 5136,
        IndustryData::TABLE_ACTIVITIES => 19303,
        IndustryData::TABLE_MATERIALS => 36839,
        IndustryData::TABLE_PRODUCTS => 6384,
        IndustryData::TABLE_SKILLS => 22584,
        IndustryData::TABLE_PI_SCHEMATICS => 68,
        IndustryData::TABLE_PI_TYPES => 203,
        IndustryData::TABLE_FILTERS => 18,
        IndustryData::TABLE_FILTER_TARGETS => 77,
        IndustryData::TABLE_STRUCTURE_BONUSES => 744,
    ];

    public function test_a_full_build_passes(): void
    {
        $this->assertSame([], SdeValidator::problems(self::BUILD_3714173));
    }

    /** A floor right at what CCP ships would refuse a build that only lost a few rows. */
    public function test_every_floor_leaves_room_under_a_real_build(): void
    {
        foreach (SdeValidator::MINIMUM_ROWS as $table => $minimum) {
            $this->assertLessThanOrEqual(0.9 * self::BUILD_3714173[$table], $minimum, $table);
        }
    }

    public function test_every_table_the_import_fills_has_a_floor(): void
    {
        $this->assertEqualsCanonicalizing(IndustryData::DATA_TABLES, array_keys(SdeValidator::MINIMUM_ROWS));
    }

    public function test_a_short_or_missing_table_is_named(): void
    {
        $counts = self::BUILD_3714173;
        $counts[IndustryData::TABLE_TYPES] = 120;
        unset($counts[IndustryData::TABLE_STRUCTURE_BONUSES]);

        $this->assertSame([
            IndustryData::TABLE_TYPES . ' has 120 rows, expected at least 40,000',
            IndustryData::TABLE_STRUCTURE_BONUSES . ' has 0 rows, expected at least 300',
        ], SdeValidator::problems($counts));
    }

    public function test_the_datasets_cover_everything_the_import_reads(): void
    {
        $importer = file_get_contents(dirname(__DIR__, 2) . '/src/Sde/SdeImporter.php');
        preg_match_all("/records\('([A-Za-z_]+)'/", $importer, $read);

        $this->assertEqualsCanonicalizing(array_unique(array_merge(['_sde'], $read[1])), SdeValidator::DATASETS);
    }
}
