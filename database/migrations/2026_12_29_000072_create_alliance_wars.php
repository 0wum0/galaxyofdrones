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
        if (! Schema::hasTable('alliance_wars')) {
            Schema::create('alliance_wars', function (Blueprint $table) {
                $table->id();
                // The history stays if an alliance is dissolved.
                $table->foreignId('attacker_id')->nullable()->constrained('alliances')->nullOnDelete();
                $table->foreignId('defender_id')->nullable()->constrained('alliances')->nullOnDelete();
                $table->string('attacker_name', 40);
                $table->string('defender_name', 40);
                $table->unsignedBigInteger('attacker_points')->default(0);
                $table->unsignedBigInteger('defender_points')->default(0);
                $table->string('winner', 10)->nullable();
                $table->unsignedBigInteger('loot')->default(0);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->boolean('is_announced')->default(false);
                $table->timestamp('finished_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('alliance_war_scores')) {
            Schema::create('alliance_war_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('alliance_war_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->boolean('is_attacker');
                $table->unsignedBigInteger('points')->default(0);
                $table->timestamps();
                $table->unique(['alliance_war_id', 'user_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('alliance_war_scores');
        Schema::dropIfExists('alliance_wars');
    }
};
