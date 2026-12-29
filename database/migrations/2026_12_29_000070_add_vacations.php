<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const COLUMNS = ['vacation_started_at' => 'timestamp', 'vacation_until' => 'timestamp', 'vacation_reminded_at' => 'timestamp'];

    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        foreach (static::COLUMNS as $column => $type) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(array_keys(static::COLUMNS)));
    }
};
