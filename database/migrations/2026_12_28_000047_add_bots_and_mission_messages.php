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
        if (! Schema::hasColumn('users', 'is_bot')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_bot')->default(false)->index();
                $table->unsignedTinyInteger('bot_skill')->nullable();
                $table->unsignedTinyInteger('bot_behavior')->nullable();
                $table->timestamp('bot_next_at')->nullable();
            });
        }

        // A message without a sender comes from the game.
        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedInteger('sender_id')->nullable()->change();
        });

        if (! Schema::hasColumn('messages', 'mission_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->unsignedBigInteger('mission_id')->nullable();
                $table->foreign('mission_id')
                    ->references('id')
                    ->on('missions')
                    ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('messages')->whereNull('sender_id')->delete();

        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign(['mission_id']);
            $table->dropColumn('mission_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedInteger('sender_id')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_bot']);
            $table->dropColumn(['is_bot', 'bot_skill', 'bot_behavior', 'bot_next_at']);
        });
    }
};
