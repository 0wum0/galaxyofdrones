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
        if (! Schema::hasTable('news')) {
            Schema::create('news', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20)->index();
                $table->string('image', 40);
                $table->text('data');
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        // The prices of the last days for the news about the market.
        if (! Schema::hasTable('market_sales')) {
            Schema::create('market_sales', function (Blueprint $table) {
                $table->id();
                $table->string('item', 20)->index();
                $table->unsignedBigInteger('quantity');
                $table->unsignedBigInteger('price');
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        // They are sent by the cronjob, so nobody has to wait for Discord.
        if (! Schema::hasTable('discord_messages')) {
            Schema::create('discord_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->text('content');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'discord_webhook')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('discord_webhook')->nullable();
                $table->string('discord_types', 100)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['discord_webhook', 'discord_types']);
        });

        Schema::dropIfExists('discord_messages');
        Schema::dropIfExists('market_sales');
        Schema::dropIfExists('news');
    }
};
