<?php

use App\Support\Universe;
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
        // A running season has its own copy of the tables.
        foreach (['', Universe::PREFIX] as $prefix) {
            // The seconds an attack has waited for the fleets which join it.
            if (Schema::hasTable("{$prefix}movements") && ! Schema::hasColumn("{$prefix}movements", 'waited')) {
                Schema::table("{$prefix}movements", fn (Blueprint $table) => $table->unsignedInteger('waited')->default(0));
            }

            // Friends without a common alliance can help each other too.
            if (Schema::hasTable("{$prefix}alliance_transfers")) {
                Schema::table("{$prefix}alliance_transfers", fn (Blueprint $table) => $table->unsignedBigInteger('alliance_id')->nullable()->change());
            }
        }

        // The last present of both sides and if it is opened.
        foreach (['user', 'friend'] as $side) {
            if (Schema::hasTable('friendships') && ! Schema::hasColumn('friendships', "{$side}_gift_on")) {
                Schema::table('friendships', fn (Blueprint $table) => $table->date("{$side}_gift_on")->nullable());
            }

            if (Schema::hasTable('friendships') && ! Schema::hasColumn('friendships', "{$side}_gift_open")) {
                Schema::table('friendships', fn (Blueprint $table) => $table->boolean("{$side}_gift_open")->default(false));
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('movements', fn (Blueprint $table) => $table->dropColumn('waited'));
        Schema::table('friendships', fn (Blueprint $table) => $table->dropColumn(['user_gift_on', 'friend_gift_on', 'user_gift_open', 'friend_gift_open']));
    }
};
