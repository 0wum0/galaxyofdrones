<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSyncVersionToUsersAndPlanetsTables extends Migration
{
    /**
     * The tables with an indexed expiration time.
     *
     * @var string[]
     */
    protected $timedTables = [
        'constructions', 'upgrades', 'trainings', 'researches', 'movements',
    ];

    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_version')->default(0);
        });

        Schema::table('planets', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_version')->default(0);
        });

        foreach ($this->timedTables as $timedTable) {
            Schema::table($timedTable, function (Blueprint $table) {
                $table->index('ended_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        foreach ($this->timedTables as $timedTable) {
            Schema::table($timedTable, function (Blueprint $table) {
                $table->dropIndex(['ended_at']);
            });
        }

        Schema::table('planets', function (Blueprint $table) {
            $table->dropColumn('sync_version');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sync_version');
        });
    }
}
