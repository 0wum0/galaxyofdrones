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
        // Null means that the player has not started the campaign.
        if (! Schema::hasColumn('users', 'campaign_step')) {
            Schema::table('users', fn (Blueprint $table) => $table->unsignedSmallInteger('campaign_step')->nullable());
        }

        if (! Schema::hasColumn('users', 'campaign_base')) {
            Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('campaign_base')->default(0));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['campaign_step', 'campaign_base']));
    }
};
