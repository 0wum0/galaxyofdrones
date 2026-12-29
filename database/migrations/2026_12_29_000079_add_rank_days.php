<?php

use App\Models\Season;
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
            if (Schema::hasTable("{$prefix}users") && ! Schema::hasColumn("{$prefix}users", 'is_online_visible')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->boolean('is_online_visible')->default(true));
            }
        }

        $this->createDays();

        if (! Universe::isSeason() && $season = Season::running()) {
            Universe::inSeason($season, fn () => $this->createDays());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('rank_days');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_online_visible'));
    }

    /**
     * The places of every day, for the arrows and the charts.
     */
    protected function createDays()
    {
        if (Schema::hasTable('rank_days')) {
            return;
        }

        Schema::create('rank_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('day')->index();
            $table->unsignedBigInteger('experience')->default(0);
            $table->unsignedInteger('pve')->default(0);
            $table->unsignedInteger('pvp')->default(0);
            $table->unsignedInteger('planet')->default(0);
            $table->unique(['user_id', 'day']);
        });
    }
};
