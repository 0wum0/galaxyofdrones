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
        if (! Schema::hasTable('battle_stories')) {
            Schema::create('battle_stories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('battle_log_id');
                $table->foreign('battle_log_id')->references('id')->on('battle_logs')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                // Empty if the model did not write a usable text.
                $table->text('texts')->nullable();
                $table->timestamps();
                $table->unique(['battle_log_id', 'user_id']);
                $table->index('created_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('battle_stories');
    }
};
