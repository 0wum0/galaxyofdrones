<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        if (! Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_admin')->default(false);
            });
        }

        foreach (['buildings', 'units', 'resources'] as $name) {
            if (! Schema::hasColumn($name, 'sprite_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedInteger('sprite_id')->nullable();
                });
            }
        }

        // The administrator of an existing installation.
        DB::table('users')
            ->where('id', 1)
            ->whereIn('email', array_filter((array) config('debug.emails')))
            ->update(['is_admin' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });

        foreach (['buildings', 'units', 'resources'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('sprite_id');
            });
        }
    }
};
