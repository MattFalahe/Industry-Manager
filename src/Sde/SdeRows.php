<?php

namespace IndustryManager\Sde;

use IndustryManager\Helpers\IndustryActivity;

/**
 * Turns one record of CCP's export into rows for the plugin's tables. No
 * database, no state: the importer decides where the rows go.
 */
class SdeRows
{
    /** Longest name a string column holds. */
    public const NAME_LENGTH = 255;

    /** Activity names as blueprints.jsonl spells them. */
    public const BLUEPRINT_ACTIVITIES = [
        'manufacturing' => IndustryActivity::MANUFACTURING,
        'research_time' => IndustryActivity::RESEARCH_TE,
        'research_material' => IndustryActivity::RESEARCH_ME,
        'copying' => IndustryActivity::COPYING,
        'invention' => IndustryActivity::INVENTION,
        'reaction' => IndustryActivity::REACTIONS,
    ];

    /** The same activities as industryModifierSources.jsonl spells them. */
    public const MODIFIER_ACTIVITIES = [
        'manufacturing' => IndustryActivity::MANUFACTURING,
        'researchTime' => IndustryActivity::RESEARCH_TE,
        'researchMaterial' => IndustryActivity::RESEARCH_ME,
        'copying' => IndustryActivity::COPYING,
        'invention' => IndustryActivity::INVENTION,
        'reaction' => IndustryActivity::REACTIONS,
    ];

    public const BONUSES = ['material', 'time', 'cost'];

    /**
     * English name of a localised field. A plain string is used as it is,
     * which is how industryTargetFilters names its filters.
     */
    public static function name($field): string
    {
        if (is_string($field)) {
            $name = $field;
        } elseif (is_array($field)) {
            $name = (string) ($field['en'] ?? (reset($field) ?: ''));
        } else {
            $name = '';
        }

        return mb_substr($name, 0, self::NAME_LENGTH);
    }

    /** Does the English name run past what the column holds? */
    public static function nameTooLong($field): bool
    {
        $name = is_array($field) ? (string) ($field['en'] ?? '') : (string) $field;

        return mb_strlen($name) > self::NAME_LENGTH;
    }

    public static function category(array $d): array
    {
        return [
            'category_id' => (int) $d['_key'],
            'name' => self::name($d['name'] ?? ''),
            'published' => ! empty($d['published']),
        ];
    }

    public static function group(array $d): array
    {
        return [
            'group_id' => (int) $d['_key'],
            'category_id' => (int) ($d['categoryID'] ?? 0),
            'name' => self::name($d['name'] ?? ''),
            'published' => ! empty($d['published']),
        ];
    }

    /**
     * @param  array<int,int>  $groupCategories  group id => category id
     */
    public static function type(array $d, array $groupCategories): array
    {
        $group = (int) ($d['groupID'] ?? 0);

        return [
            'type_id' => (int) $d['_key'],
            'group_id' => $group,
            'category_id' => $groupCategories[$group] ?? null,
            'name' => self::name($d['name'] ?? ''),
            'market_group_id' => isset($d['marketGroupID']) ? (int) $d['marketGroupID'] : null,
            'meta_group_id' => isset($d['metaGroupID']) ? (int) $d['metaGroupID'] : null,
            'published' => ! empty($d['published']),
            'volume' => isset($d['volume']) ? (float) $d['volume'] : null,
            'packaged_volume' => isset($d['packagedVolume']) ? (float) $d['packagedVolume'] : null,
            'portion_size' => isset($d['portionSize']) ? (int) $d['portionSize'] : null,
        ];
    }

    /**
     * One blueprint and everything under it. A material, product or skill
     * listed twice within one activity keeps its first entry: CCP's own data
     * repeats a few skills, and the tables key on them.
     *
     * @return array{blueprint:array, activities:array[], materials:array[], products:array[], skills:array[], duplicates:int, unknown_activities:string[]}
     */
    public static function blueprint(array $d): array
    {
        $bp = (int) ($d['blueprintTypeID'] ?? $d['_key']);
        $out = [
            'blueprint' => [
                'blueprint_type_id' => $bp,
                'max_production_limit' => isset($d['maxProductionLimit']) ? (int) $d['maxProductionLimit'] : null,
            ],
            'activities' => [],
            'materials' => [],
            'products' => [],
            'skills' => [],
            'duplicates' => 0,
            'unknown_activities' => [],
        ];

        foreach (($d['activities'] ?? []) as $activityName => $activity) {
            $act = self::BLUEPRINT_ACTIVITIES[$activityName] ?? null;
            if ($act === null) {
                $out['unknown_activities'][] = (string) $activityName;
                continue;
            }

            $out['activities'][] = [
                'blueprint_type_id' => $bp,
                'activity_id' => $act,
                'time' => (int) ($activity['time'] ?? 0),
            ];

            $seen = [];
            foreach (($activity['materials'] ?? []) as $m) {
                $id = (int) $m['typeID'];
                if (isset($seen[$id])) {
                    $out['duplicates']++;
                    continue;
                }
                $seen[$id] = true;
                $out['materials'][] = [
                    'blueprint_type_id' => $bp,
                    'activity_id' => $act,
                    'material_type_id' => $id,
                    'quantity' => (int) $m['quantity'],
                ];
            }

            $seen = [];
            foreach (($activity['products'] ?? []) as $p) {
                $id = (int) $p['typeID'];
                if (isset($seen[$id])) {
                    $out['duplicates']++;
                    continue;
                }
                $seen[$id] = true;
                $out['products'][] = [
                    'blueprint_type_id' => $bp,
                    'activity_id' => $act,
                    'product_type_id' => $id,
                    'quantity' => (int) $p['quantity'],
                    'probability' => isset($p['probability']) ? (float) $p['probability'] : null,
                ];
            }

            $seen = [];
            foreach (($activity['skills'] ?? []) as $s) {
                $id = (int) $s['typeID'];
                if (isset($seen[$id])) {
                    $out['duplicates']++;
                    continue;
                }
                $seen[$id] = true;
                $out['skills'][] = [
                    'blueprint_type_id' => $bp,
                    'activity_id' => $act,
                    'skill_type_id' => $id,
                    'level' => (int) $s['level'],
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{schematic:array, types:array[]}
     */
    public static function schematic(array $d): array
    {
        $id = (int) $d['_key'];
        $types = [];
        foreach (($d['types'] ?? []) as $t) {
            $types[(int) $t['_key']] = [
                'schematic_id' => $id,
                'type_id' => (int) $t['_key'],
                'quantity' => (int) $t['quantity'],
                'is_input' => ! empty($t['isInput']),
            ];
        }

        return [
            'schematic' => [
                'schematic_id' => $id,
                'name' => self::name($d['name'] ?? ''),
                'cycle_time' => (int) ($d['cycleTime'] ?? 0),
            ],
            'types' => array_values($types),
        ];
    }

    /**
     * @return array{filter:array, targets:array[]}
     */
    public static function filter(array $d): array
    {
        $id = (int) $d['_key'];
        $targets = [];
        foreach (['category' => 'categoryIDs', 'group' => 'groupIDs'] as $kind => $field) {
            foreach (array_unique(array_map('intval', $d[$field] ?? [])) as $target) {
                $targets[] = ['filter_id' => $id, 'target_kind' => $kind, 'target_id' => $target];
            }
        }

        return [
            'filter' => ['filter_id' => $id, 'name' => self::name($d['name'] ?? '')],
            'targets' => $targets,
        ];
    }

    /**
     * Which attribute of a structure or rig changes which part of which
     * activity, and for what (a filter, or 0 for everything).
     *
     * @return array<int,array{source_type_id:int, activity_id:int, bonus:string, filter_id:int, attribute_id:int}>
     */
    public static function modifierSources(array $d): array
    {
        $source = (int) $d['_key'];
        $rows = [];
        foreach (self::MODIFIER_ACTIVITIES as $name => $act) {
            foreach (($d[$name] ?? []) as $bonus => $items) {
                if (! in_array($bonus, self::BONUSES, true)) {
                    continue;
                }
                foreach ($items as $item) {
                    $rows[] = [
                        'source_type_id' => $source,
                        'activity_id' => $act,
                        'bonus' => $bonus,
                        'filter_id' => (int) ($item['filterID'] ?? 0),
                        'attribute_id' => (int) $item['dogmaAttributeID'],
                    ];
                }
            }
        }

        return $rows;
    }
}
