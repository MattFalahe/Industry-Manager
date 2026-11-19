<?php

namespace IndustryManager\Helpers;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Type names for pages built on SeAT's live data (blueprints, jobs, colonies,
 * structures). The plugin's own types come first, being the newer build;
 * SeAT's copy fills in until the first import lands, and on a box that cannot
 * reach CCP. Recipe pages don't need this: their data arrives in the same
 * import as the types.
 */
class TypeNames
{
    public static function join(Builder $query, string $column, string $alias): Builder
    {
        return $query
            ->leftJoin(IndustryData::TABLE_TYPES . ' as ' . $alias, $alias . '.type_id', '=', $column)
            ->leftJoin('invTypes as ' . $alias . '_seat', $alias . '_seat.typeID', '=', $column);
    }

    public static function name(string $alias, string $as): Expression
    {
        return DB::raw("COALESCE($alias.name, {$alias}_seat.typeName) as $as");
    }

    public static function groupId(string $alias, string $as): Expression
    {
        return DB::raw("COALESCE($alias.group_id, {$alias}_seat.groupID) as $as");
    }

    /** The columns a GROUP BY needs for name(). */
    public static function nameColumns(string $alias): array
    {
        return [$alias . '.name', $alias . '_seat.typeName'];
    }

    /**
     * @param  int[]  $typeIds
     * @return array<int,string>
     */
    public static function names(array $typeIds): array
    {
        $typeIds = array_values(array_unique(array_map('intval', $typeIds)));
        if ($typeIds === []) {
            return [];
        }

        $names = DB::table(IndustryData::TABLE_TYPES)
            ->whereIn('type_id', $typeIds)
            ->pluck('name', 'type_id')
            ->all();

        $missing = array_values(array_diff($typeIds, array_keys($names)));
        if ($missing !== []) {
            $names += DB::table('invTypes')->whereIn('typeID', $missing)->pluck('typeName', 'typeID')->all();
        }

        return $names;
    }

    public static function nameOf(int $typeId): ?string
    {
        return self::names([$typeId])[$typeId] ?? null;
    }
}
