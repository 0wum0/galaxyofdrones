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
        if (! Schema::hasTable('rescues')) {
            Schema::create('rescues', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                // While the fleet still flies, it can turn around.
                $table->unsignedInteger('movement_id')->nullable();
                $table->unsignedInteger('home_id');
                $table->unsignedInteger('refuge_id');
                $table->json('units');
                $table->json('resources');
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('rescues');
    }
};
