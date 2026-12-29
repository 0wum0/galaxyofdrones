<?php

use App\Support\Universe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The bought skins belong to the account in the main
     * game, the chosen ones are shown in both galaxies.
     */
    public function up()
    {
        if (! Schema::hasTable('skins')) {
            Schema::create('skins', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('slot', 10);
                $table->string('type', 20);
                $table->unsignedInteger('solarion');
                $table->timestamps();
                $table->unique(['user_id', 'slot', 'type']);
            });
        }

        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasTable("{$prefix}users") && ! Schema::hasColumn("{$prefix}users", 'skins')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->string('skins')->nullable());
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('skins');

        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasColumn("{$prefix}users", 'skins')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->dropColumn('skins'));
            }
        }
    }
};
