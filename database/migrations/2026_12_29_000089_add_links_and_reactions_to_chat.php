<?php

use App\Support\Universe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    const COLUMNS = [
        'chat_messages' => ['link', 'reactions'],
        'alliance_messages' => ['link', 'reactions'],
        'messages' => ['link'],
    ];

    /**
     * Run the migrations. A link is a planet, a battle or an offer.
     */
    public function up()
    {
        foreach (['', Universe::PREFIX] as $prefix) {
            foreach (static::COLUMNS as $name => $columns) {
                foreach ($columns as $column) {
                    if (Schema::hasTable($prefix.$name) && ! Schema::hasColumn($prefix.$name, $column)) {
                        Schema::table($prefix.$name, fn (Blueprint $table) => $table->text($column)->nullable());
                    }
                }
            }
        }

        // The game asks for the last change every few seconds.
        if (! Schema::hasIndex('chat_messages', ['updated_at'])) {
            Schema::table('chat_messages', fn (Blueprint $table) => $table->index('updated_at'));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropIndex(['updated_at']));

        foreach (['', Universe::PREFIX] as $prefix) {
            foreach (static::COLUMNS as $name => $columns) {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($prefix.$name, $column)) {
                        Schema::table($prefix.$name, fn (Blueprint $table) => $table->dropColumn($column));
                    }
                }
            }
        }
    }
};
