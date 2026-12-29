<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. They can be repeated if the server stopped them.
     */
    public function up()
    {
        if (! Schema::hasTable('titans')) {
            Schema::create('titans', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('level');
                $table->unsignedTinyInteger('state')->default(0);
                $table->unsignedBigInteger('health');
                $table->unsignedBigInteger('max_health');
                $table->dateTime('ended_at')->index();
                $table->dateTime('finished_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('titan_scores')) {
            Schema::create('titan_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('titan_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->unsignedBigInteger('damage')->default(0);
                $table->timestamps();
                $table->unique(['titan_id', 'user_id']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('enemies', 'titan_id')) {
            Schema::table('enemies', function (Blueprint $table) {
                $table->unsignedBigInteger('titan_id')->nullable()->index();
            });
        }

        // Who wants to be reminded of the daily reward gets the reminder of the event too.
        if (Schema::hasTable('push_subscriptions')) {
            foreach (DB::table('push_subscriptions')->get(['id', 'types']) as $subscription) {
                $types = json_decode($subscription->types, true) ?: [];

                if (in_array('daily', $types, true) && ! in_array('event', $types, true)) {
                    DB::table('push_subscriptions')->where('id', $subscription->id)->update(['types' => json_encode([...$types, 'event'])]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('titan_scores');
        Schema::dropIfExists('titans');
        Schema::table('enemies', function (Blueprint $table) {
            $table->dropIndex(['titan_id']);
            $table->dropColumn('titan_id');
        });
    }
};
