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
        // The devices belong to the main game, the season only has messages.
        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->char('hash', 64)->unique();
                $table->text('endpoint');
                $table->string('public_key', 100);
                $table->string('auth_token', 40);
                $table->string('types', 200);
                $table->unsignedTinyInteger('failures')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('push_messages')) {
            Schema::create('push_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('type', 20);
                $table->string('title', 200);
                $table->string('text', 500)->default('');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_subscriptions');
    }
};
