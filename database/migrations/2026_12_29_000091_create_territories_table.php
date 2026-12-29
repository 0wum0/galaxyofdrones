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
        if (! Schema::hasTable('territories')) {
            Schema::create('territories', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('x');
                $table->unsignedSmallInteger('y');
                $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('points');
                $table->dateTime('taken_at');
                $table->timestamps();
                $table->unique(['x', 'y']);
            });
        }

        if (! Schema::hasColumn('planets', 'territory_bonus')) {
            Schema::table('planets', function (Blueprint $table) {
                $table->unsignedSmallInteger('territory_bonus')->default(0);
            });
        }

        if (! Schema::hasColumn('alliances', 'color')) {
            Schema::table('alliances', function (Blueprint $table) {
                $table->unsignedTinyInteger('color')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('territories');
        Schema::table('planets', fn (Blueprint $table) => $table->dropColumn('territory_bonus'));
        Schema::table('alliances', fn (Blueprint $table) => $table->dropColumn('color'));
    }
};
