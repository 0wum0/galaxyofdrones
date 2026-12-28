<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const COLUMNS = ['start_x', 'start_y', 'end_x', 'end_y'];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasColumn('movements', 'target_id')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->unsignedBigInteger('target_id')->nullable()->index();
            });
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('movements', $column)) {
                Schema::table('movements', function (Blueprint $table) use ($column) {
                    $table->unsignedInteger($column)->nullable();
                });
            }
        }

        if (! Schema::hasColumn('movements', 'is_joined')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->boolean('is_joined')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropIndex(['target_id']);
        });

        Schema::table('movements', function (Blueprint $table) {
            $table->dropColumn(array_merge(['target_id', 'is_joined'], self::COLUMNS));
        });
    }
};
