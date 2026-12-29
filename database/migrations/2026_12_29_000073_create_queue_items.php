<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasTable('queue_items')) {
            Schema::create('queue_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('grid_id');
                $table->foreign('grid_id')->references('id')->on('grids')->cascadeOnDelete();
                // Without a unit it is an upgrade of the building.
                $table->unsignedInteger('unit_id')->nullable();
                $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
                $table->unsignedInteger('quantity')->nullable();
                $table->timestamps();
            });
        }

        // The introduction can not be hidden anymore. In a season nobody needs it.
        if (! DB::getTablePrefix()) {
            DB::table('users')->where('is_tutorial_hidden', true)->update(['is_tutorial_hidden' => false]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('queue_items');
    }
};
