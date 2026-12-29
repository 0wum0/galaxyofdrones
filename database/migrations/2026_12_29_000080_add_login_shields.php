<?php

use App\Support\Universe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            if (! Schema::hasTable("{$prefix}users") || Schema::hasColumn("{$prefix}users", 'login_record')) {
                continue;
            }

            Schema::table("{$prefix}users", function (Blueprint $table) {
                $table->unsignedInteger('login_record')->default(0);
                $table->unsignedTinyInteger('login_shields')->default(0);
                $table->date('login_reminded_on')->nullable();
            });

            DB::table("{$prefix}users")->where('login_streak', '>', 0)->update(['login_record' => DB::raw('login_streak')]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['login_record', 'login_shields', 'login_reminded_on']));
    }
};
