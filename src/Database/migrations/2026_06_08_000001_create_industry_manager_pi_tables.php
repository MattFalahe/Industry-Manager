<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Planetary Industry projects: production objectives plus the planets that
 * supply them. Required-vs-supply is worked out at read time from the
 * schematic tree and the planets' live outputs, so nothing here copies data
 * SeAT already syncs.
 *
 * Early dev installs created these as im_pi_*. Those are renamed in place so
 * the projects people made there survive.
 */
class CreateIndustryManagerPiTables extends Migration
{
    private const RENAMED = [
        'im_pi_projects' => 'industry_manager_pi_projects',
        'im_pi_project_objectives' => 'industry_manager_pi_project_objectives',
        'im_pi_project_planets' => 'industry_manager_pi_project_planets',
    ];

    public function up(): void
    {
        foreach (self::RENAMED as $old => $new) {
            if (Schema::hasTable($old) && ! Schema::hasTable($new)) {
                Schema::rename($old, $new);
            }
        }

        if (! Schema::hasTable('industry_manager_pi_projects')) {
            Schema::create('industry_manager_pi_projects', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->bigInteger('user_id')->index();
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('industry_manager_pi_project_objectives')) {
            Schema::create('industry_manager_pi_project_objectives', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('project_id')->index();
                $table->integer('type_id');
                $table->bigInteger('target_quantity')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('industry_manager_pi_project_planets')) {
            Schema::create('industry_manager_pi_project_planets', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('project_id')->index();
                $table->bigInteger('character_id');
                $table->integer('planet_id');
                $table->timestamps();

                $table->unique(['project_id', 'character_id', 'planet_id'], 'im_pi_proj_planet_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_manager_pi_project_planets');
        Schema::dropIfExists('industry_manager_pi_project_objectives');
        Schema::dropIfExists('industry_manager_pi_projects');
    }
}
