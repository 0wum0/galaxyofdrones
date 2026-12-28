<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const COLUMNS = ['via_x', 'via_y', 'out_x', 'out_y'];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasTable('sectors')) {
            Schema::create('sectors', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('type', 20);
                $table->unsignedInteger('x');
                $table->unsignedInteger('y');
                $table->unsignedInteger('radius');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('wormholes')) {
            Schema::create('wormholes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('x');
                $table->unsignedInteger('y');
                $table->unsignedInteger('end_x');
                $table->unsignedInteger('end_y');
                $table->dateTime('ended_at')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('wrecks')) {
            Schema::create('wrecks', function (Blueprint $table) {
                $table->bigIncrements('id');
                // Only this player knows the place.
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedInteger('x');
                $table->unsignedInteger('y');
                $table->text('resources');
                $table->boolean('has_blackbox')->default(false);
                $table->dateTime('ended_at')->index();
                $table->timestamps();
                $table->index(['x', 'y']);
            });
        }

        if (! Schema::hasColumn('movements', 'wreck_id')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->unsignedBigInteger('wreck_id')->nullable();
            });
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('movements', $column)) {
                Schema::table('movements', function (Blueprint $table) use ($column) {
                    $table->unsignedInteger($column)->nullable();
                });
            }
        }

        if (! Schema::hasColumn('users', 'wreck_spawned_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dateTime('wreck_spawned_at')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('wreck_spawned_at');
        });

        Schema::table('movements', function (Blueprint $table) {
            $table->dropColumn(array_merge(['wreck_id'], self::COLUMNS));
        });

        Schema::dropIfExists('wrecks');
        Schema::dropIfExists('wormholes');
        Schema::dropIfExists('sectors');
    }
};
