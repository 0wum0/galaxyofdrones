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
        if (! Schema::hasColumn('officers', 'settings')) {
            Schema::table('officers', function (Blueprint $table) {
                // The wishes of the player: lists, reserves, prices.
                $table->text('settings')->nullable();
            });
        }

        if (! Schema::hasColumn('officers', 'is_tried')) {
            Schema::table('officers', function (Blueprint $table) {
                // The first day is free, but only once.
                $table->boolean('is_tried')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('officers', function (Blueprint $table) {
            $table->dropColumn(['settings', 'is_tried']);
        });
    }
};
