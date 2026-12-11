<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each user's production setup, and the facilities an admin adds for
 * structures the corporation uses but doesn't own. A structure the
 * corporation owns is never copied here: its rigs are read from SeAT each
 * time, so a refit shows up on its own.
 */
class CreateIndustryManagerWorkbenchTables extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('industry_manager_setups')) {
            Schema::create('industry_manager_setups', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->bigInteger('user_id');
                // 'structure' (a corporation structure), 'facility' (added
                // by an admin) or 'station' (an NPC station, no bonuses).
                $table->string('facility_kind', 10)->default('station');
                $table->unsignedBigInteger('facility_id')->nullable();
                // Where an NPC station stands; the other kinds carry their own.
                $table->unsignedInteger('solar_system_id')->nullable();
                // Whose skills set job time and slots; null picks the main.
                $table->bigInteger('character_id')->nullable();
                $table->unsignedTinyInteger('component_me')->default(10);
                $table->unsignedTinyInteger('component_te')->default(20);
                $table->boolean('build_reactions')->default(true);
                $table->boolean('count_personal')->default(true);
                // JSON: corporation id => hangar divisions (1-7) that count.
                $table->text('corporation_divisions')->nullable();
                // Count only stock and job output in the facility's system.
                $table->boolean('stock_in_system_only')->default(false);
                $table->unsignedSmallInteger('max_job_days')->default(30);
                $table->timestamps();

                $table->unique('user_id', 'im_setups_user');
            });
        }

        if (! Schema::hasTable('industry_manager_facilities')) {
            Schema::create('industry_manager_facilities', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->unsignedInteger('structure_type_id');
                $table->unsignedInteger('solar_system_id');
                // JSON list of the fitted rigs' type ids.
                $table->text('rig_type_ids')->nullable();
                // Percent the owner charges; job fees use it once they exist.
                $table->double('facility_tax')->nullable();
                $table->bigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_manager_facilities');
        Schema::dropIfExists('industry_manager_setups');
    }
}
