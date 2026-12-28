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
        if (Schema::hasTable('market_offers')) {
            return;
        }

        Schema::create('market_offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('resource_id')->nullable();
            $table->foreign('resource_id')->references('id')->on('resources')->cascadeOnDelete();
            $table->unsignedInteger('unit_id')->nullable();
            $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('price');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('market_offers');
    }
};
