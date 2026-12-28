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
        if (! Schema::hasColumn('contracts', 'movement_id')) {
            Schema::table('contracts', function (Blueprint $table) {
                $table->unsignedBigInteger('movement_id')->nullable()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex(['movement_id']);
            $table->dropColumn('movement_id');
        });
    }
};
