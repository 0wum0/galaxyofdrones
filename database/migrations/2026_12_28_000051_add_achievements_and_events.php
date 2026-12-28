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
        if (! Schema::hasTable('galaxy_events')) {
            Schema::create('galaxy_events', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20);
                $table->unsignedInteger('bonus');
                $table->unsignedTinyInteger('state')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_achievements')) {
            Schema::create('user_achievements', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 20);
                $table->unsignedTinyInteger('tier');
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }

        if (! Schema::hasColumn('users', 'title')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('title', 30)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('title');
        });

        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('galaxy_events');
    }
};
