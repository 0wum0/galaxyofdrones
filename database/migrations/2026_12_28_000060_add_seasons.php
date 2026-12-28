<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The galaxy of a season has its own tables with a
     * prefix, only these two belong to the main game.
     */
    public function up()
    {
        if (! Schema::hasTable('seasons')) {
            Schema::create('seasons', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('number')->unique();
                $table->unsignedTinyInteger('state')->default(0)->index();
                $table->float('speed');
                $table->unsignedInteger('size');
                $table->unsignedInteger('bot_count');
                $table->unsignedInteger('hold_time');
                $table->dateTime('starts_at');
                $table->dateTime('artifact_at');
                $table->dateTime('ended_at');
                // These numbers belong to the tables of the season.
                $table->unsignedInteger('artifact_planet_id')->nullable();
                $table->unsignedInteger('holder_id')->nullable();
                $table->string('holder_name')->nullable();
                $table->dateTime('held_since')->nullable();
                $table->string('winner_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('season_results')) {
            Schema::create('season_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('season_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedInteger('place');
                $table->unsignedInteger('level');
                $table->unsignedInteger('planet_count');
                $table->unsignedBigInteger('energy')->default(0);
                $table->unsignedInteger('solarion')->default(0);
                $table->timestamps();
                $table->unique(['season_id', 'user_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('season_results');
        Schema::dropIfExists('seasons');
    }
};
