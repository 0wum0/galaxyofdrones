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
        if (! Schema::hasTable('enemies')) {
            Schema::create('enemies', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('type');
                $table->unsignedSmallInteger('level');
                $table->unsignedInteger('planet_id')->unique();
                $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
                $table->unsignedInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreignId('alliance_id')->nullable()->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('health');
                $table->unsignedBigInteger('max_health');
                $table->unsignedBigInteger('energy');
                $table->unsignedBigInteger('experience');
                $table->unsignedInteger('solarion');
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('enemy_damages')) {
            Schema::create('enemy_damages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('enemy_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedBigInteger('damage')->default(0);
                $table->timestamps();

                $table->unique(['enemy_id', 'user_id']);
            });
        }

        $this->columns('movements', 'enemy_id', function (Blueprint $table) {
            // No foreign key: the fleet has to know that its enemy is gone.
            $table->unsignedBigInteger('enemy_id')->nullable();
        });

        $this->columns('battle_logs', 'enemy_type', function (Blueprint $table) {
            $table->unsignedTinyInteger('enemy_type')->nullable();
            $table->unsignedSmallInteger('enemy_level')->nullable();
            $table->unsignedBigInteger('enemy_damage')->nullable();
            $table->unsignedBigInteger('enemy_health')->nullable();
        });

        $this->columns('alliances', 'boss_level', function (Blueprint $table) {
            $table->unsignedSmallInteger('boss_level')->default(0);
            $table->timestamp('boss_summoned_at')->nullable();
        });

        $this->columns('users', 'pirate_spawned_at', function (Blueprint $table) {
            $table->timestamp('pirate_spawned_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        foreach ([
            'users' => ['pirate_spawned_at'],
            'alliances' => ['boss_level', 'boss_summoned_at'],
            'battle_logs' => ['enemy_type', 'enemy_level', 'enemy_damage', 'enemy_health'],
            'movements' => ['enemy_id'],
        ] as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn($columns));
        }

        Schema::dropIfExists('enemy_damages');
        Schema::dropIfExists('enemies');
    }

    protected function columns($table, $column, Closure $callback)
    {
        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, $callback);
        }
    }
};
