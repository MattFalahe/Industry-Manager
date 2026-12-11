<?php

namespace IndustryManager\Helpers;

/**
 * What a facility does to one job: the structure's own bonus times each
 * fitted rig's, for the job's activity and what it makes. A rig counts when
 * its filter covers the product's group or category, or when it has no
 * filter at all. A rig carries one row per product group it serves, so its
 * rows never stack with each other; two rigs do.
 */
class FacilityBonus
{
    public const NONE = ['material' => 1.0, 'time' => 1.0, 'cost' => 1.0];

    /**
     * @param  iterable  $rows  bonus rows of the structure and its rigs
     * @param  array<int,array{category?:int[],group?:int[]}>  $targets  by filter id
     * @return array{material:float,time:float,cost:float}
     */
    public static function multipliers(iterable $rows, array $targets, int $activityId, ?int $groupId, ?int $categoryId, ?string $band): array
    {
        $bySource = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            if ((int) $row['activity_id'] !== $activityId
                || ! self::covers((int) $row['filter_id'], $targets, $groupId, $categoryId)) {
                continue;
            }

            // A rig that scales with security does nothing until the band is known.
            $modifier = StructureBonus::modifier($row, $band);
            if ($modifier === null) {
                continue;
            }

            $source = (int) $row['source_type_id'];
            $bonus = (string) $row['bonus'];
            $bySource[$source][$bonus] = isset($bySource[$source][$bonus])
                ? min($bySource[$source][$bonus], $modifier)
                : $modifier;
        }

        $out = self::NONE;
        foreach ($bySource as $bonuses) {
            foreach ($bonuses as $bonus => $modifier) {
                if (isset($out[$bonus])) {
                    $out[$bonus] *= $modifier;
                }
            }
        }

        return $out;
    }

    /** @param  array<int,array{category?:int[],group?:int[]}>  $targets */
    public static function covers(int $filterId, array $targets, ?int $groupId, ?int $categoryId): bool
    {
        if ($filterId === 0) {
            return true;
        }

        $target = $targets[$filterId] ?? null;
        if ($target === null) {
            return false;
        }

        return ($groupId !== null && in_array($groupId, $target['group'] ?? [], true))
            || ($categoryId !== null && in_array($categoryId, $target['category'] ?? [], true));
    }
}
