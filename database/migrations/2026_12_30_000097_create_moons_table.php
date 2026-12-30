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
        if (! Schema::hasTable('moons')) {
            Schema::create('moons', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('planet_id')->unique();
                $table->unsignedInteger('user_id')->nullable()->index();
                $table->unsignedTinyInteger('type')->default(0);
                $table->unsignedInteger('x');
                $table->unsignedInteger('y');
                $table->unsignedTinyInteger('mine')->default(0);
                $table->unsignedTinyInteger('reactor')->default(0);
                $table->unsignedTinyInteger('radar')->default(0);
                $table->unsignedTinyInteger('fortress')->default(0);
                // The building which is under construction.
                $table->string('building', 16)->nullable();
                $table->timestamp('ended_at')->nullable()->index();
                $table->timestamp('protected_until')->nullable();
                $table->timestamps();

                $table->index(['x', 'y']);
                $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('movements', 'moon_id')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->unsignedBigInteger('moon_id')->nullable()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropIndex(['moon_id']);
            $table->dropColumn('moon_id');
        });
        Schema::dropIfExists('moons');
    }
};
