<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them. The
     * hearts belong to the main game, so a running season needs no copy.
     */
    public function up()
    {
        if (! Schema::hasTable('planet_hearts')) {
            Schema::create('planet_hearts', function (Blueprint $table) {
                $table->id();
                // The monday of the week.
                $table->date('week');
                $table->unsignedInteger('planet_id');
                $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
                // A new owner does not get the hearts of the old one.
                $table->unsignedInteger('owner_id');
                $table->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->boolean('is_counted')->default(false);
                $table->timestamps();
                $table->unique(['week', 'planet_id', 'user_id']);
                $table->index(['week', 'user_id']);
                $table->index(['is_counted', 'week']);
            });
        }

        if (! Schema::hasTable('planet_awards')) {
            Schema::create('planet_awards', function (Blueprint $table) {
                $table->id();
                $table->date('week');
                $table->unsignedTinyInteger('place');
                $table->unsignedInteger('planet_id');
                $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('name');
                $table->unsignedInteger('hearts');
                $table->timestamps();
                $table->unique(['week', 'place']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('planet_awards');
        Schema::dropIfExists('planet_hearts');
    }
};
