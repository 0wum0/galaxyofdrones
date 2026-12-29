<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them. The
     * tournaments belong to the main game, so a running season needs no copy.
     */
    public function up()
    {
        if (! Schema::hasTable('tournaments')) {
            Schema::create('tournaments', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20);
                $table->dateTime('starts_at');
                $table->dateTime('ended_at')->index();
                $table->dateTime('finished_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tournament_scores')) {
            Schema::create('tournament_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedBigInteger('points')->default(0);
                // Who reached the points first is better.
                $table->dateTime('reached_at')->nullable();
                $table->unsignedTinyInteger('stage')->default(0);
                $table->unsignedInteger('place')->nullable();
                $table->timestamps();
                $table->unique(['tournament_id', 'user_id']);
                $table->index(['tournament_id', 'points']);
                $table->index(['user_id', 'place']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('tournament_scores');
        Schema::dropIfExists('tournaments');
    }
};
