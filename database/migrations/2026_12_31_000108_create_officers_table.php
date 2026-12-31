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
        if (! Schema::hasTable('officers')) {
            Schema::create('officers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 10);
                $table->unsignedTinyInteger('percent');
                // The energy or the resources of all days together.
                $table->unsignedBigInteger('total')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('last_run_at')->nullable();
                $table->boolean('is_finished')->default(false);
                $table->timestamps();
                $table->unique(['user_id', 'type']);
            });
        }

        if (! Schema::hasColumn('stocks', 'officer_kept')) {
            Schema::table('stocks', function (Blueprint $table) {
                // What the officers leave on the planet and what waits for a freighter.
                $table->unsignedInteger('officer_kept')->default(0);
                $table->unsignedInteger('officer_due')->default(0);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('officers');

        Schema::table('stocks', function (Blueprint $table) {
            $table->dropColumn(['officer_kept', 'officer_due']);
        });
    }
};
