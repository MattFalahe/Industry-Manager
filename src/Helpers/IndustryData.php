<?php

namespace IndustryManager\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The plugin's static-data tables, and whether they hold anything yet.
 *
 * They are filled by industry-manager:sde-import from CCP's own export, never
 * from SeAT's SDE tables. Until the first import lands they exist but are
 * empty, so every recipe page checks for rows, not just for the table, and
 * shows a "not loaded yet" notice instead of an empty result.
 */
class IndustryData
{
    public const TABLE_CATEGORIES = 'industry_manager_sde_categories';
    public const TABLE_GROUPS = 'industry_manager_sde_groups';
    public const TABLE_TYPES = 'industry_manager_sde_types';
    public const TABLE_BLUEPRINTS = 'industry_manager_sde_blueprints';
    public const TABLE_ACTIVITIES = 'industry_manager_sde_blueprint_activities';
    public const TABLE_MATERIALS = 'industry_manager_sde_blueprint_materials';
    public const TABLE_PRODUCTS = 'industry_manager_sde_blueprint_products';
    public const TABLE_SKILLS = 'industry_manager_sde_blueprint_skills';
    public const TABLE_PI_SCHEMATICS = 'industry_manager_sde_pi_schematics';
    public const TABLE_PI_TYPES = 'industry_manager_sde_pi_schematic_types';
    public const TABLE_FILTERS = 'industry_manager_sde_filters';
    public const TABLE_FILTER_TARGETS = 'industry_manager_sde_filter_targets';
    public const TABLE_STRUCTURE_BONUSES = 'industry_manager_sde_structure_bonuses';

    public const TABLE_SETUPS = 'industry_manager_setups';
    public const TABLE_FACILITIES = 'industry_manager_facilities';

    public const TABLE_IMPORTS = 'industry_manager_sde_imports';
    public const TABLE_STATE = 'industry_manager_sde_state';

    /** Every table an import replaces, in the order it writes them. */
    public const DATA_TABLES = [
        self::TABLE_CATEGORIES,
        self::TABLE_GROUPS,
        self::TABLE_TYPES,
        self::TABLE_BLUEPRINTS,
        self::TABLE_ACTIVITIES,
        self::TABLE_MATERIALS,
        self::TABLE_PRODUCTS,
        self::TABLE_SKILLS,
        self::TABLE_PI_SCHEMATICS,
        self::TABLE_PI_TYPES,
        self::TABLE_FILTERS,
        self::TABLE_FILTER_TARGETS,
        self::TABLE_STRUCTURE_BONUSES,
    ];

    /**
     * Pages ask several times per request, and each answer is a query, so the
     * answers are kept for the rest of the request.
     */
    private static ?bool $installedMemo = null;

    private static ?bool $piInstalledMemo = null;

    private static ?string $versionMemo = null;

    /** Are the manufacturing, invention and reaction recipes loaded? */
    public static function isInstalled(): bool
    {
        if (self::$installedMemo !== null) {
            return self::$installedMemo;
        }

        try {
            self::$installedMemo = Schema::hasTable(self::TABLE_MATERIALS)
                && DB::table(self::TABLE_MATERIALS)->exists();
        } catch (\Throwable $e) {
            self::$installedMemo = false;
        }

        return self::$installedMemo;
    }

    /**
     * Are the planetary schematics loaded? Colonies themselves come from SeAT
     * and show either way; this only gates the schematic lookups.
     */
    public static function isPiInstalled(): bool
    {
        if (self::$piInstalledMemo !== null) {
            return self::$piInstalledMemo;
        }

        try {
            self::$piInstalledMemo = Schema::hasTable(self::TABLE_PI_TYPES)
                && DB::table(self::TABLE_PI_TYPES)->exists();
        } catch (\Throwable $e) {
            self::$piInstalledMemo = false;
        }

        return self::$piInstalledMemo;
    }

    public static function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Forget the per-request answers, after an import in the same process. */
    public static function flush(): void
    {
        self::$installedMemo = null;
        self::$piInstalledMemo = null;
        self::$versionMemo = null;
    }

    /**
     * Part of every recipe cache key. It names the import, not just the build,
     * so a forced re-import of the same build still drops the cached recipes.
     */
    public static function recipeVersion(): string
    {
        if (self::$versionMemo !== null) {
            return self::$versionMemo;
        }

        try {
            $last = DB::table(self::TABLE_IMPORTS)
                ->where('status', 'success')
                ->orderByDesc('id')
                ->first(['id', 'build_number']);

            return self::$versionMemo = $last ? ($last->build_number . '-' . $last->id) : 'none';
        } catch (\Throwable $e) {
            return 'none';
        }
    }
}
