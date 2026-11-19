<?php

namespace IndustryManager\Tests\Unit;

use IndustryManager\Helpers\IndustryData;
use IndustryManager\Sde\SdeArchive;
use IndustryManager\Sde\SdeException;
use IndustryManager\Sde\SdeImporter;
use IndustryManager\Sde\SdeValidator;
use IndustryManager\Tests\Support\ExportFixture;
use IndustryManager\Tests\Support\MemoryWriter;
use PHPUnit\Framework\TestCase;

class SdeImporterTest extends TestCase
{
    private MemoryWriter $writer;

    protected function setUp(): void
    {
        $this->writer = new MemoryWriter();
    }

    protected function tearDown(): void
    {
        ExportFixture::removeAll();
    }

    /** Runs the real import over a fixture export, with no floors unless given. */
    private function import(array $datasets, array $minimums = [], int $batch = SdeImporter::BATCH): array
    {
        $archive = new SdeArchive(ExportFixture::zip($datasets));
        try {
            return (new SdeImporter($this->writer, $batch, $minimums))->import($archive);
        } finally {
            $archive->close();
        }
    }

    /**
     * The columns the migration gives each table, read from the migration
     * itself, without the ids the database fills in.
     *
     * @return array<string,string[]>
     */
    private static function migrationColumns(): array
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Database/migrations/2026_06_08_000002_create_industry_manager_sde_tables.php');
        preg_match_all("/'(industry_manager_sde_[a-z_]+)' => function \(Blueprint \\\$table\) \{(.*?)\n\s+\},/s", $source, $tables, PREG_SET_ORDER);

        $columns = [];
        foreach ($tables as [, $table, $body]) {
            preg_match_all("/\\\$table->(?!index|primary|unique|increments|bigIncrements|timestamps)\w+\('([a-z_]+)'/", $body, $names);
            $columns[$table] = $names[1];
        }

        return $columns;
    }

    public function test_it_clears_every_table_inside_one_transaction_then_commits(): void
    {
        $this->import(ExportFixture::datasets());

        $log = $this->writer->log;
        $clears = array_filter($log, fn ($l) => str_starts_with($l, 'clear '));
        $inserts = array_filter($log, fn ($l) => str_starts_with($l, 'insert '));

        $this->assertSame('begin', $log[0]);
        $this->assertSame('commit', end($log));
        $this->assertNotContains('rollback', $log);
        $this->assertSame(array_map(fn ($t) => "clear $t", array_reverse(IndustryData::DATA_TABLES)), array_values($clears));
        $this->assertLessThan(min(array_keys($inserts)), max(array_keys($clears)), 'Every table is cleared before the first insert');
    }

    public function test_it_reports_the_build_and_what_it_wrote(): void
    {
        $result = $this->import(ExportFixture::datasets());

        $this->assertSame(3714173, $result['build']);
        $this->assertSame('2026-11-18T11:22:46Z', $result['release_date']);
        $this->assertSame([
            IndustryData::TABLE_CATEGORIES => 5,
            IndustryData::TABLE_GROUPS => 5,
            IndustryData::TABLE_TYPES => 6,
            IndustryData::TABLE_BLUEPRINTS => 1,
            IndustryData::TABLE_ACTIVITIES => 5,
            IndustryData::TABLE_MATERIALS => 4,
            IndustryData::TABLE_PRODUCTS => 2,
            IndustryData::TABLE_SKILLS => 4,
            IndustryData::TABLE_PI_SCHEMATICS => 1,
            IndustryData::TABLE_PI_TYPES => 3,
            IndustryData::TABLE_FILTERS => 2,
            IndustryData::TABLE_FILTER_TARGETS => 9,
            IndustryData::TABLE_STRUCTURE_BONUSES => 6,
        ], $result['counts']);

        foreach ($result['counts'] as $table => $rows) {
            $this->assertCount($rows, $this->writer->rows[$table], $table);
        }
    }

    /** A row with a column the table lacks, or without one it needs, fails every insert on a live install. */
    public function test_every_row_has_exactly_the_columns_its_table_has(): void
    {
        $this->import(ExportFixture::datasets());
        $columns = self::migrationColumns();

        $this->assertEqualsCanonicalizing(IndustryData::DATA_TABLES, array_intersect(array_keys($columns), IndustryData::DATA_TABLES));
        foreach (IndustryData::DATA_TABLES as $table) {
            foreach ($this->writer->rows[$table] as $row) {
                $this->assertEqualsCanonicalizing($columns[$table], array_keys($row), $table);
            }
        }
    }

    public function test_the_raitaru_and_its_rig_are_worth_what_ccp_says(): void
    {
        $this->import(ExportFixture::datasets());

        $bonuses = [];
        foreach ($this->writer->rows[IndustryData::TABLE_STRUCTURE_BONUSES] as $row) {
            $bonuses[$row['source_type_id'] . ' ' . $row['activity_id'] . ' ' . $row['bonus']] = $row;
        }

        $this->assertSame(0.99, $bonuses['35825 1 material']['value']);
        $this->assertSame(0.85, $bonuses['35825 1 time']['value']);
        $this->assertSame(0.97, $bonuses['35825 5 cost']['value']);
        $this->assertSame('multiplier', $bonuses['35825 1 material']['kind']);

        $rig = $bonuses['43920 1 material'];
        $this->assertSame(['percent', -2.0, 2, 1.0, 1.9, 2.1], [$rig['kind'], $rig['value'], $rig['filter_id'], $rig['high_sec'], $rig['low_sec'], $rig['null_sec']]);
    }

    public function test_rows_go_in_batches_of_the_size_asked_for(): void
    {
        $this->import(ExportFixture::datasets(), [], 2);

        $types = array_values(array_filter($this->writer->log, fn ($l) => str_starts_with($l, 'insert ' . IndustryData::TABLE_TYPES . ' ')));
        $this->assertSame(['insert ' . IndustryData::TABLE_TYPES . ' 2', 'insert ' . IndustryData::TABLE_TYPES . ' 2', 'insert ' . IndustryData::TABLE_TYPES . ' 2'], $types);
    }

    public function test_it_notes_what_it_skipped_and_what_does_not_add_up(): void
    {
        $datasets = ExportFixture::datasets();
        $datasets['types'][] = $datasets['types'][0];
        $datasets['types'][] = ['_key' => 99001, 'groupID' => 18, 'name' => ['en' => str_repeat('x', 300)]];
        $datasets['blueprints'][0]['activities']['reverse_engineering'] = ['time' => 60];
        $datasets['industryModifierSources'][] = ['_key' => 99002, 'manufacturing' => ['time' => [['dogmaAttributeID' => 2602]]]];

        $result = $this->import($datasets);

        $this->assertSame(7, $result['counts'][IndustryData::TABLE_TYPES]);
        $this->assertSame([
            '1 names longer than 255 characters were cut short',
            "1 repeated entries in CCP's data were skipped",
            'Blueprint activities not recognised: reverse_engineering',
            "1 blueprint products have no type in CCP's types",
            '1 structure or rig bonuses could not be traced to a value',
        ], $result['notes']);
    }

    public function test_an_import_short_of_its_floors_rolls_back_and_leaves_the_tables_as_they_were(): void
    {
        try {
            $this->import(ExportFixture::datasets(), [IndustryData::TABLE_TYPES => 40000]);
            $this->fail('An import under its floor went through');
        } catch (SdeException $e) {
            $this->assertStringStartsWith('Not imported: ' . IndustryData::TABLE_TYPES . ' has 6 rows', $e->getMessage());
        }

        $this->assertSame('rollback', end($this->writer->log));
        $this->assertNotContains('commit', $this->writer->log);
    }

    public function test_the_real_floors_are_what_an_import_must_reach_by_default(): void
    {
        $archive = new SdeArchive(ExportFixture::zip(ExportFixture::datasets()));
        try {
            (new SdeImporter($this->writer))->import($archive);
            $this->fail('The fixture export passed the real floors');
        } catch (SdeException $e) {
            $this->assertCount(count(SdeValidator::MINIMUM_ROWS), explode('; ', substr($e->getMessage(), strlen('Not imported: '))));
        } finally {
            $archive->close();
        }
    }

    public function test_an_export_missing_a_dataset_is_refused_before_anything_is_touched(): void
    {
        $datasets = ExportFixture::datasets();
        unset($datasets['typeDogma']);

        try {
            $this->import($datasets);
            $this->fail('An export without typeDogma was imported');
        } catch (SdeException $e) {
            $this->assertSame('The export has no typeDogma', $e->getMessage());
        }

        $this->assertSame([], $this->writer->log);
    }

    public function test_a_broken_line_part_way_through_rolls_back(): void
    {
        $datasets = ExportFixture::datasets();
        $datasets['blueprints'] = json_encode($datasets['blueprints'][0]) . "\n{\"_key\":688,";

        try {
            $this->import($datasets);
            $this->fail('A broken blueprints file was imported');
        } catch (SdeException $e) {
            $this->assertSame('blueprints line 2 is not valid JSON', $e->getMessage());
        }

        $this->assertSame('begin', $this->writer->log[0]);
        $this->assertSame('rollback', end($this->writer->log));
    }

    /**
     * Runs only when IM_SDE_ZIP points at a real export from CCP, as the
     * floors are set against one.
     */
    public function test_a_real_export_from_ccp_imports_cleanly(): void
    {
        $path = getenv('IM_SDE_ZIP');
        if (! $path || ! is_file($path)) {
            $this->markTestSkipped('Set IM_SDE_ZIP to a CCP JSONL export to run this');
        }

        $archive = new SdeArchive($path);
        try {
            $result = (new SdeImporter($this->writer))->import($archive);
        } finally {
            $archive->close();
        }

        $this->assertSame([], SdeValidator::problems($result['counts']));
        $this->assertSame('commit', end($this->writer->log));

        $raitaru = array_filter($this->writer->rows[IndustryData::TABLE_STRUCTURE_BONUSES], fn ($r) => $r['source_type_id'] === 35825 && $r['activity_id'] === 1 && $r['bonus'] === 'material');
        $this->assertSame([0.99], array_values(array_column($raitaru, 'value')));
    }
}
