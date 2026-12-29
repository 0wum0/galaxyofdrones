<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The tour through the menu is the new tenth step. Who already was behind
     * it keeps the same step.
     */
    public function up()
    {
        DB::table('users')->where('tutorial_step', '>=', 9)->increment('tutorial_step');
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('users')->where('tutorial_step', '>=', 10)->decrement('tutorial_step');
    }
};
