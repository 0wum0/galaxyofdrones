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
        if (! Schema::hasColumn('users', 'return_stage')) {
            Schema::table('users', function (Blueprint $table) {
                // Nobody gets an email without this consent.
                $table->dateTime('return_consent_at')->nullable();
                $table->dateTime('return_asked_at')->nullable();
                $table->dateTime('return_sent_at')->nullable();
                $table->unsignedTinyInteger('return_stage')->default(0);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'return_consent_at', 'return_asked_at', 'return_sent_at', 'return_stage',
        ]));
    }
};
