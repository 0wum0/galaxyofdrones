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
        if (! Schema::hasTable('battle_shares')) {
            Schema::create('battle_shares', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('battle_log_id');
                $table->foreign('battle_log_id')->references('id')->on('battle_logs')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('token', 32)->unique();
                $table->unsignedInteger('views')->default(0);
                $table->timestamps();
                $table->unique(['battle_log_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('player_days')) {
            Schema::create('player_days', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->date('day')->index();
                $table->unique(['user_id', 'day']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('player_days');
        Schema::dropIfExists('battle_shares');
    }
};
