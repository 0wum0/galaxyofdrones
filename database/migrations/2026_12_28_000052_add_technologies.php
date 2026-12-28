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
        if (! Schema::hasTable('user_technologies')) {
            Schema::create('user_technologies', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 20);
                $table->unsignedTinyInteger('level')->default(0);
                $table->timestamp('ended_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }

        if (! Schema::hasColumn('users', 'technology_path')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('technology_path', 20)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('technology_path');
        });

        Schema::dropIfExists('user_technologies');
    }
};
