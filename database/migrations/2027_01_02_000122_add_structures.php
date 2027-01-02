<?php

use App\Models\Building;
use App\Support\Structures;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const COLUMNS = ['mining_bonus', 'repair_bonus', 'research_time_bonus'];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        foreach (static::COLUMNS as $column) {
            if (! Schema::hasColumn('buildings', $column)) {
                Schema::table('buildings', function (Blueprint $table) use ($column) {
                    $table->double($column)->unsigned()->nullable();
                });
            }
        }

        // A new game gets all buildings from the seeder.
        if (Building::exists()) {
            Structures::create();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Building::whereIn('sprite_id', range(11, 18))->get()->each->delete();

        Schema::table('buildings', function (Blueprint $table) {
            $table->dropColumn(static::COLUMNS);
        });
    }
};
