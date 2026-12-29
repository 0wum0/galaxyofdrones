<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. A bug report has a picture and the details of the
     * device.
     */
    public function up()
    {
        if (Schema::hasColumn('ticket_messages', 'picture')) {
            return;
        }

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->string('picture', 32)->nullable();
            $table->text('device')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropColumn(['picture', 'device']);
        });
    }
};
