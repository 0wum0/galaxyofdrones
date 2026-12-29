<?php

use App\Support\Universe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The global chat belongs to the main game. The players
     * of the season have the same columns, but theirs is not used.
     */
    public function up()
    {
        if (! Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('message', 500);
                $table->timestamps();
                $table->index('created_at');
            });
        }

        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasTable("{$prefix}users") && ! Schema::hasColumn("{$prefix}users", 'chat_read_id')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->unsignedBigInteger('chat_read_id')->default(0));
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('chat_messages');

        foreach (['', Universe::PREFIX] as $prefix) {
            if (Schema::hasColumn("{$prefix}users", 'chat_read_id')) {
                Schema::table("{$prefix}users", fn (Blueprint $table) => $table->dropColumn('chat_read_id'));
            }
        }
    }
};
