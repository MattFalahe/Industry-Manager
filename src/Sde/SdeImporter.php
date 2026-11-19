<?php

namespace IndustryManager\Sde;

use IndustryManager\Helpers\IndustryData;

/**
 * Reads one CCP export and replaces the plugin's static-data tables with it,
 * all or nothing.
 *
 * The small datasets, and everything the structure bonuses need, are read
 * before the transaction opens, so a problem there stops the import before a
 * single row is touched. Types and blueprints are streamed into the open
 * transaction in batches; if anything is wrong at the end, it rolls back and
 * the previous build stays.
 */
class SdeImporter
{
    public const BATCH = 500;

    private RowWriter $writer;

    private int $batch;

    /** @var array<string,int> */
    private array $minimums;

    /** @var array<string,array[]> */
    private array $buffers = [];

    /** @var array<string,int> */
    private array $counts = [];

    /**
     * @param  array<string,int>  $minimums  the floors an import must reach;
     *         lower ones let the tests run a small export through the real import
     */
    public function __construct(RowWriter $writer, int $batch = self::BATCH, array $minimums = SdeValidator::MINIMUM_ROWS)
    {
        $this->writer = $writer;
        $this->batch = max(1, $batch);
        $this->minimums = $minimums;
    }

    /**
     * @return array{build:int, release_date:?string, counts:array<string,int>, notes:string[]}
     */
    public function import(SdeArchive $archive): array
    {
        $this->buffers = [];
        $this->counts = [];

        $missing = $archive->missing(SdeValidator::DATASETS);
        if ($missing !== []) {
            throw new SdeException('The export has no ' . implode(', ', $missing));
        }

        $build = $archive->buildInfo();

        $categories = [];
        foreach ($archive->records('categories') as $d) {
            $categories[(int) $d['_key']] = SdeRows::category($d);
        }

        $groups = [];
        $groupCategories = [];
        foreach ($archive->records('groups') as $d) {
            $row = SdeRows::group($d);
            $groups[$row['group_id']] = $row;
            $groupCategories[$row['group_id']] = $row['category_id'];
        }

        $schematics = [];
        foreach ($archive->records('planetSchematics') as $d) {
            $schematics[(int) $d['_key']] = SdeRows::schematic($d);
        }

        $filters = [];
        foreach ($archive->records('industryTargetFilters') as $d) {
            $filters[(int) $d['_key']] = SdeRows::filter($d);
        }

        $bonuses = $this->structureBonuses($archive);

        $notes = [];
        $longNames = 0;
        $duplicates = 0;
        $unknownActivities = [];
        $orphans = 0;
        $typeIds = [];
        $blueprintIds = [];

        $this->writer->begin();

        try {
            foreach (array_reverse(IndustryData::DATA_TABLES) as $table) {
                $this->writer->clear($table);
            }

            $this->addAll(IndustryData::TABLE_CATEGORIES, $categories);
            $this->addAll(IndustryData::TABLE_GROUPS, $groups);

            foreach ($archive->records('types') as $d) {
                $id = (int) $d['_key'];
                if (isset($typeIds[$id])) {
                    $duplicates++;
                    continue;
                }
                $typeIds[$id] = true;
                if (SdeRows::nameTooLong($d['name'] ?? '')) {
                    $longNames++;
                }
                $this->add(IndustryData::TABLE_TYPES, SdeRows::type($d, $groupCategories));
            }

            foreach ($archive->records('blueprints') as $d) {
                $rows = SdeRows::blueprint($d);
                $id = $rows['blueprint']['blueprint_type_id'];
                if (isset($blueprintIds[$id])) {
                    $duplicates++;
                    continue;
                }
                $blueprintIds[$id] = true;
                $duplicates += $rows['duplicates'];
                foreach ($rows['unknown_activities'] as $name) {
                    $unknownActivities[$name] = true;
                }
                foreach ($rows['products'] as $p) {
                    if (! isset($typeIds[$p['product_type_id']])) {
                        $orphans++;
                    }
                }

                $this->add(IndustryData::TABLE_BLUEPRINTS, $rows['blueprint']);
                $this->addAll(IndustryData::TABLE_ACTIVITIES, $rows['activities']);
                $this->addAll(IndustryData::TABLE_MATERIALS, $rows['materials']);
                $this->addAll(IndustryData::TABLE_PRODUCTS, $rows['products']);
                $this->addAll(IndustryData::TABLE_SKILLS, $rows['skills']);
            }

            foreach ($schematics as $s) {
                $this->add(IndustryData::TABLE_PI_SCHEMATICS, $s['schematic']);
                $this->addAll(IndustryData::TABLE_PI_TYPES, $s['types']);
            }

            foreach ($filters as $f) {
                $this->add(IndustryData::TABLE_FILTERS, $f['filter']);
                $this->addAll(IndustryData::TABLE_FILTER_TARGETS, $f['targets']);
            }

            $this->addAll(IndustryData::TABLE_STRUCTURE_BONUSES, $bonuses['rows']);

            $this->flushAll();

            $problems = SdeValidator::problems($this->counts, $this->minimums);
            if ($problems !== []) {
                throw new SdeException('Not imported: ' . implode('; ', $problems));
            }

            $this->writer->commit();
        } catch (\Throwable $e) {
            $this->writer->rollBack();

            throw $e;
        }

        if ($longNames > 0) {
            $notes[] = "$longNames names longer than " . SdeRows::NAME_LENGTH . ' characters were cut short';
        }
        if ($duplicates > 0) {
            $notes[] = "$duplicates repeated entries in CCP's data were skipped";
        }
        if ($unknownActivities !== []) {
            $notes[] = 'Blueprint activities not recognised: ' . implode(', ', array_keys($unknownActivities));
        }
        if ($orphans > 0) {
            $notes[] = "$orphans blueprint products have no type in CCP's types";
        }
        if ($bonuses['unresolved'] !== []) {
            $notes[] = count($bonuses['unresolved']) . ' structure or rig bonuses could not be traced to a value';
        }

        return [
            'build' => $build['build'],
            'release_date' => $build['release_date'],
            'counts' => $this->counts,
            'notes' => $notes,
        ];
    }

    /**
     * @return array{rows:array[], unresolved:array[]}
     */
    private function structureBonuses(SdeArchive $archive): array
    {
        $modifiers = [];
        $sources = [];
        foreach ($archive->records('industryModifierSources') as $d) {
            $sources[(int) $d['_key']] = true;
            foreach (SdeRows::modifierSources($d) as $row) {
                $modifiers[] = $row;
            }
        }

        $defaults = [];
        foreach ($archive->records('dogmaAttributes') as $d) {
            $defaults[(int) $d['_key']] = isset($d['defaultValue']) ? (float) $d['defaultValue'] : null;
        }

        $dogma = [];
        $effectIds = [];
        foreach ($archive->records('typeDogma', $sources) as $d) {
            $attributes = [];
            foreach (($d['dogmaAttributes'] ?? []) as $a) {
                $attributes[(int) $a['attributeID']] = (float) $a['value'];
            }
            $effects = [];
            foreach (($d['dogmaEffects'] ?? []) as $e) {
                $effects[] = (int) $e['effectID'];
                $effectIds[(int) $e['effectID']] = true;
            }
            $dogma[(int) $d['_key']] = ['attributes' => $attributes, 'effects' => $effects];
        }

        $effects = [];
        foreach ($archive->records('dogmaEffects', $effectIds) as $d) {
            $effects[(int) $d['_key']] = $d['modifierInfo'] ?? [];
        }

        return StructureBonusResolver::resolve($modifiers, $dogma, $effects, $defaults);
    }

    private function add(string $table, array $row): void
    {
        $this->buffers[$table][] = $row;
        $this->counts[$table] = ($this->counts[$table] ?? 0) + 1;

        if (count($this->buffers[$table]) >= $this->batch) {
            $this->writer->insert($table, $this->buffers[$table]);
            $this->buffers[$table] = [];
        }
    }

    private function addAll(string $table, iterable $rows): void
    {
        foreach ($rows as $row) {
            $this->add($table, $row);
        }
    }

    private function flushAll(): void
    {
        foreach ($this->buffers as $table => $rows) {
            if ($rows !== []) {
                $this->writer->insert($table, $rows);
            }
        }
        $this->buffers = [];
    }
}
