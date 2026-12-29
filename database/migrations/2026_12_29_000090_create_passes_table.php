<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them. The
     * pass belongs to the main game, so a running season needs no copy.
     */
    public function up()
    {
        if (! Schema::hasTable('passes')) {
            Schema::create('passes', function (Blueprint $table) {
                $table->id();
                $table->string('theme', 20);
                $table->unsignedInteger('price');
                $table->unsignedInteger('stage_points');
                $table->dateTime('starts_at');
                $table->dateTime('ended_at')->index();
                $table->dateTime('finished_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pass_scores')) {
            Schema::create('pass_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pass_id')->constrained('passes')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedInteger('points')->default(0);
                // Every day only counts until its limit.
                $table->date('day')->nullable();
                $table->unsignedInteger('day_points')->default(0);
                $table->boolean('is_premium')->default(false);
                $table->unsignedTinyInteger('free_stage')->default(0);
                $table->unsignedTinyInteger('premium_stage')->default(0);
                $table->timestamps();
                $table->unique(['pass_id', 'user_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('pass_scores');
        Schema::dropIfExists('passes');
    }
};
