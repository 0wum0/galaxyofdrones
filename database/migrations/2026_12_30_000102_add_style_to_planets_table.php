<?php

use App\Support\Universe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The columns by table. The season has its own tables, and there the
     * stars of the buildings are still missing.
     */
    const COLUMNS = [
        'grids' => ['masterwork'],
        'planets' => ['focus', 'focus_at', 'decor'],
    ];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        foreach (['', Universe::PREFIX] as $prefix) {
            foreach (static::COLUMNS as $name => $columns) {
                if (! Schema::hasTable($prefix.$name)) {
                    continue;
                }

                foreach ($columns as $column) {
                    if (! Schema::hasColumn($prefix.$name, $column)) {
                        Schema::table($prefix.$name, fn (Blueprint $table) => match ($column) {
                            'masterwork' => $table->unsignedTinyInteger($column)->default(0),
                            'focus' => $table->string($column, 16)->nullable(),
                            'focus_at' => $table->timestamp($column)->nullable(),
                            'decor' => $table->string($column)->nullable(),
                        });
                    }
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasColumn("{$prefix}planets", 'focus')) {
                Schema::table("{$prefix}planets", fn (Blueprint $table) => $table->dropColumn(static::COLUMNS['planets']));
            }
        }
    }
};
