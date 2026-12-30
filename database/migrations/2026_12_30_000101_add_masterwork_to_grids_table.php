<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasColumn('grids', 'masterwork')) {
            Schema::table('grids', function (Blueprint $table) {
                // The stars of a building which has the highest level.
                $table->unsignedTinyInteger('masterwork')->default(0);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('grids', function (Blueprint $table) {
            $table->dropColumn('masterwork');
        });
    }
};
