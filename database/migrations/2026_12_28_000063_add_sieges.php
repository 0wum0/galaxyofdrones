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
        if (! Schema::hasColumn('megastructures', 'protected_until')) {
            Schema::table('megastructures', function (Blueprint $table) {
                $table->unsignedInteger('x')->nullable();
                $table->unsignedInteger('y')->nullable();
                $table->unsignedTinyInteger('health')->default(100);
                // The health grows since this time.
                $table->timestamp('damaged_at')->nullable();
                $table->timestamp('protected_until')->nullable();
            });
        }

        if (! Schema::hasColumn('movements', 'megastructure_id')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->unsignedBigInteger('megastructure_id')->nullable()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropIndex(['megastructure_id']);
            $table->dropColumn('megastructure_id');
        });
        Schema::table('megastructures', fn (Blueprint $table) => $table->dropColumn(['x', 'y', 'health', 'damaged_at', 'protected_until']));
    }
};
