<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        if (Schema::hasTable('referrals')) {
            return;
        }

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            // The line stays without the friend, so nobody gets the rewards
            // again and again with new accounts.
            $table->unsignedInteger('friend_id')->nullable()->unique();
            $table->foreign('friend_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedTinyInteger('claimed')->default(0);
            $table->unsignedTinyInteger('notified')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('referrals');
    }
};
