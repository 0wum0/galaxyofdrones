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
        if (! Schema::hasColumn('council_sessions', 'pot')) {
            Schema::table('council_sessions', function (Blueprint $table) {
                // The collected tax of the market.
                $table->unsignedBigInteger('pot')->default(0);
            });
        }

        if (! Schema::hasColumn('wrecks', 'is_asteroid')) {
            Schema::table('wrecks', function (Blueprint $table) {
                $table->boolean('is_asteroid')->default(false);
            });
        }

        if (! Schema::hasTable('blueprints')) {
            Schema::create('blueprints', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 20);
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('blueprints');
        Schema::table('wrecks', fn (Blueprint $table) => $table->dropColumn('is_asteroid'));
        Schema::table('council_sessions', fn (Blueprint $table) => $table->dropColumn('pot'));
    }
};
