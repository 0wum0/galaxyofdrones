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
        if (! Schema::hasColumn('users', 'seen_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('seen_at')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'away_since')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('away_since')->nullable();
            });
        }

        if (! Schema::hasTable('away_entries')) {
            Schema::create('away_entries', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 20);
                $table->string('title', 200);
                $table->string('text', 500)->default('');
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        if (! Schema::hasTable('ad_views')) {
            Schema::create('ad_views', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('token', 40)->unique();
                $table->timestamp('rewarded_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchases')) {
            Schema::create('purchases', function (Blueprint $table) {
                $table->id();
                // The payment has to be kept even if the account is deleted.
                $table->unsignedInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('token', 40)->unique();
                $table->string('provider', 20);
                $table->string('pack', 20);
                $table->unsignedInteger('solarion');
                $table->unsignedInteger('amount');
                $table->string('currency', 3);
                $table->string('status', 20)->index();
                // The numbers of the provider for the order and the payment.
                $table->string('reference', 191)->nullable()->index();
                $table->string('payment', 191)->nullable()->index();
                $table->timestamp('consented_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('ad_views');
        Schema::dropIfExists('away_entries');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['seen_at', 'away_since']);
        });
    }
};
