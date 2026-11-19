<?php

namespace IndustryManager\Sde;

use IndustryManager\Helpers\IndustryData;

/**
 * Last look before an import commits. A truncated download or a reshaped
 * export would otherwise replace good tables with empty ones, so each table
 * has to come in at a floor well under what CCP ships (November 2026: 53,927
 * types, 5,136 blueprints, 68 schematics, 744 structure and rig bonuses).
 */
class SdeValidator
{
    public const MINIMUM_ROWS = [
        IndustryData::TABLE_CATEGORIES => 30,
        IndustryData::TABLE_GROUPS => 1000,
        IndustryData::TABLE_TYPES => 40000,
        IndustryData::TABLE_BLUEPRINTS => 4000,
        IndustryData::TABLE_ACTIVITIES => 10000,
        IndustryData::TABLE_MATERIALS => 20000,
        IndustryData::TABLE_PRODUCTS => 4000,
        IndustryData::TABLE_SKILLS => 10000,
        IndustryData::TABLE_PI_SCHEMATICS => 50,
        IndustryData::TABLE_PI_TYPES => 150,
        IndustryData::TABLE_FILTERS => 10,
        IndustryData::TABLE_FILTER_TARGETS => 30,
        IndustryData::TABLE_STRUCTURE_BONUSES => 300,
    ];

    /** The datasets an import reads. */
    public const DATASETS = [
        '_sde',
        'categories',
        'groups',
        'types',
        'blueprints',
        'planetSchematics',
        'industryTargetFilters',
        'industryModifierSources',
        'dogmaAttributes',
        'dogmaEffects',
        'typeDogma',
    ];

    /**
     * @param  array<string,int>  $counts  table => rows written
     * @param  array<string,int>  $minimums  table => least rows it may have
     * @return string[] what is wrong, empty when nothing is
     */
    public static function problems(array $counts, array $minimums = self::MINIMUM_ROWS): array
    {
        $problems = [];
        foreach ($minimums as $table => $minimum) {
            $rows = $counts[$table] ?? 0;
            if ($rows < $minimum) {
                $problems[] = sprintf('%s has %s rows, expected at least %s', $table, number_format($rows), number_format($minimum));
            }
        }

        return $problems;
    }
}
