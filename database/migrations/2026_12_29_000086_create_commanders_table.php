<?php

use App\Support\Universe;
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
        // A running season has its own copy of the tables.
        foreach (['', Universe::PREFIX] as $prefix) {
            if (! Schema::hasTable("{$prefix}users")) {
                continue;
            }

            if (! Schema::hasColumn("{$prefix}users", 'commander_traces')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->unsignedInteger('commander_traces')->default(0));
            }

            if (Schema::hasTable("{$prefix}commanders")) {
                continue;
            }

            Schema::create("{$prefix}commanders", function (Blueprint $table) use ($prefix) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->string('type', 20);
                $table->unsignedInteger('experience')->default(0);
                // Without a foreign key: the commander is back as soon as the fleet is gone.
                $table->unsignedBigInteger('movement_id')->nullable()->index();
                $table->timestamp('rests_until')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'type']);
                $table->foreign('user_id')->references('id')->on("{$prefix}users")->cascadeOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('commanders');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('commander_traces'));
    }
};
