<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each user prices a build, and how they buy and sell there. Prices
 * come from Manager Core, so without it these columns are simply unused.
 */
class AddIndustryManagerSetupPricingColumns extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('industry_manager_setups')) {
            return;
        }

        $columns = [
            // A Manager Core market key; null prices at Jita.
            'market' => fn (Blueprint $t) => $t->string('market', 64)->nullable(),
            // 'sell' buys from sell orders, 'buy' places buy orders, 'split' is between.
            'material_price' => fn (Blueprint $t) => $t->string('material_price', 5)->default('sell'),
            // 'sell' lists a sell order, 'buy' sells straight to buy orders.
            'product_price' => fn (Blueprint $t) => $t->string('product_price', 5)->default('sell'),
            // Whose Accounting and Broker Relations set the taxes; null is the skills character.
            'seller_character_id' => fn (Blueprint $t) => $t->bigInteger('seller_character_id')->nullable(),
            // Percent, when the user knows it: a structure owner's fee, or standings at a station.
            'broker_fee' => fn (Blueprint $t) => $t->double('broker_fee')->nullable(),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('industry_manager_setups', $name)) {
                Schema::table('industry_manager_setups', fn (Blueprint $t) => $add($t));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('industry_manager_setups')) {
            return;
        }

        foreach (['broker_fee', 'seller_character_id', 'product_price', 'material_price', 'market'] as $name) {
            if (Schema::hasColumn('industry_manager_setups', $name)) {
                Schema::table('industry_manager_setups', fn (Blueprint $t) => $t->dropColumn($name));
            }
        }
    }
}
