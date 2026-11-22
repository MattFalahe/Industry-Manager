<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The plugin's own copy of the static data it needs, imported straight from
 * CCP by industry-manager:sde-import. SeAT's SDE tables are pinned to an older
 * build and miss newer types and blueprints, and SeAT's import replaces its
 * tables wholesale, so nothing here is shared with them.
 */
class CreateIndustryManagerSdeTables extends Migration
{
    /**
     * Table name => definition. Kept apart from up() so the same shapes can be
     * built as temporary tables when the importer is checked against a live
     * database without touching the real ones.
     *
     * @return array<string,\Closure>
     */
    public static function definitions(): array
    {
        return [
            'industry_manager_sde_categories' => function (Blueprint $table) {
                $table->unsignedInteger('category_id')->primary();
                $table->string('name');
                $table->boolean('published')->default(false);
            },
            'industry_manager_sde_groups' => function (Blueprint $table) {
                $table->unsignedInteger('group_id')->primary();
                $table->unsignedInteger('category_id');
                $table->string('name');
                $table->boolean('published')->default(false);

                $table->index('category_id', 'im_sde_groups_category');
            },
            'industry_manager_sde_types' => function (Blueprint $table) {
                $table->unsignedInteger('type_id')->primary();
                $table->unsignedInteger('group_id');
                $table->unsignedInteger('category_id')->nullable();
                $table->string('name');
                $table->unsignedInteger('market_group_id')->nullable();
                $table->unsignedInteger('meta_group_id')->nullable();
                $table->boolean('published')->default(false);
                $table->double('volume')->nullable();
                // What the type takes up packaged: a ship is ten or more times
                // smaller than assembled. Buyback Manager reads this column for
                // its haul fees, so it keeps its name.
                $table->double('packaged_volume')->nullable();
                $table->unsignedInteger('portion_size')->nullable();

                $table->index('group_id', 'im_sde_types_group');
            },
            'industry_manager_sde_blueprints' => function (Blueprint $table) {
                $table->unsignedInteger('blueprint_type_id')->primary();
                $table->unsignedInteger('max_production_limit')->nullable();
            },
            'industry_manager_sde_blueprint_activities' => function (Blueprint $table) {
                $table->unsignedInteger('blueprint_type_id');
                $table->unsignedTinyInteger('activity_id');
                $table->unsignedInteger('time');

                $table->primary(['blueprint_type_id', 'activity_id'], 'im_sde_bp_activities_pk');
            },
            'industry_manager_sde_blueprint_materials' => function (Blueprint $table) {
                $table->unsignedInteger('blueprint_type_id');
                $table->unsignedTinyInteger('activity_id');
                $table->unsignedInteger('material_type_id');
                $table->unsignedInteger('quantity');

                $table->primary(['blueprint_type_id', 'activity_id', 'material_type_id'], 'im_sde_bp_materials_pk');
                $table->index('material_type_id', 'im_sde_bp_materials_material');
            },
            'industry_manager_sde_blueprint_products' => function (Blueprint $table) {
                $table->unsignedInteger('blueprint_type_id');
                $table->unsignedTinyInteger('activity_id');
                $table->unsignedInteger('product_type_id');
                $table->unsignedInteger('quantity');
                // Invention only: the base chance of this outcome, 0 to 1.
                $table->double('probability')->nullable();

                $table->primary(['blueprint_type_id', 'activity_id', 'product_type_id'], 'im_sde_bp_products_pk');
                $table->index(['activity_id', 'product_type_id'], 'im_sde_bp_products_activity_product');
            },
            'industry_manager_sde_blueprint_skills' => function (Blueprint $table) {
                $table->unsignedInteger('blueprint_type_id');
                $table->unsignedTinyInteger('activity_id');
                $table->unsignedInteger('skill_type_id');
                $table->unsignedTinyInteger('level');

                $table->primary(['blueprint_type_id', 'activity_id', 'skill_type_id'], 'im_sde_bp_skills_pk');
            },
            'industry_manager_sde_pi_schematics' => function (Blueprint $table) {
                $table->unsignedInteger('schematic_id')->primary();
                $table->string('name');
                $table->unsignedInteger('cycle_time');
            },
            'industry_manager_sde_pi_schematic_types' => function (Blueprint $table) {
                $table->unsignedInteger('schematic_id');
                $table->unsignedInteger('type_id');
                $table->unsignedInteger('quantity');
                $table->boolean('is_input');

                $table->primary(['schematic_id', 'type_id'], 'im_sde_pi_types_pk');
                $table->index(['is_input', 'type_id'], 'im_sde_pi_types_output');
            },
            'industry_manager_sde_filters' => function (Blueprint $table) {
                $table->unsignedInteger('filter_id')->primary();
                $table->string('name');
            },
            'industry_manager_sde_filter_targets' => function (Blueprint $table) {
                $table->unsignedInteger('filter_id');
                // 'category' or 'group'
                $table->string('target_kind', 8);
                $table->unsignedInteger('target_id');

                $table->primary(['filter_id', 'target_kind', 'target_id'], 'im_sde_filter_targets_pk');
            },
            'industry_manager_sde_structure_bonuses' => function (Blueprint $table) {
                $table->increments('id');
                // A structure or a rig.
                $table->unsignedInteger('source_type_id');
                $table->unsignedTinyInteger('activity_id');
                // 'material', 'time' or 'cost'
                $table->string('bonus', 8);
                // 0 when the bonus applies to everything the activity makes.
                $table->unsignedInteger('filter_id')->default(0);
                $table->unsignedInteger('attribute_id');
                $table->unsignedInteger('value_attribute_id');
                // 'multiplier' (structures, 0.99) or 'percent' (rigs, -2.0)
                $table->string('kind', 10);
                $table->double('value');
                // Rigs only: how the percent scales with system security.
                $table->double('high_sec')->nullable();
                $table->double('low_sec')->nullable();
                $table->double('null_sec')->nullable();

                $table->index(['source_type_id', 'activity_id'], 'im_sde_bonuses_source');
            },
            'industry_manager_sde_imports' => function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('build_number')->nullable();
                $table->timestamp('release_date')->nullable();
                // 'download' or 'file'
                $table->string('source', 16);
                // 'queued', 'running', 'success' or 'failed'
                $table->string('status', 16);
                $table->text('message')->nullable();
                $table->text('row_counts')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'id'], 'im_sde_imports_status');
            },
            'industry_manager_sde_state' => function (Blueprint $table) {
                $table->string('name', 64)->primary();
                $table->string('value')->nullable();
                $table->timestamp('updated_at')->nullable();
            },
        ];
    }

    public function up(): void
    {
        foreach (self::definitions() as $name => $definition) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, $definition);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::definitions())) as $name) {
            Schema::dropIfExists($name);
        }
    }
}
