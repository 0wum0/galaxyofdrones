<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them. The
     * friends belong to the account in the main game.
     */
    public function up()
    {
        if (Schema::hasTable('friendships')) {
            return;
        }

        Schema::create('friendships', function (Blueprint $table) {
            $table->id();
            // The player who has asked.
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('friend_id');
            $table->foreign('friend_id')->references('id')->on('users')->cascadeOnDelete();
            $table->dateTime('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'friend_id']);
            $table->index(['friend_id', 'accepted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('friendships');
    }
};
