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
        // Without a time the player is blocked until an administrator changes it.
        foreach (['banned_until' => 'timestamp', 'ban_reason' => 'string'] as $column => $type) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }

        // The reports belong to the main game, also those of the season.
        if (! Schema::hasTable('reports')) {
            Schema::create('reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedInteger('reporter_id')->nullable();
                $table->foreign('reporter_id')->references('id')->on('users')->nullOnDelete();
                $table->string('type', 10);
                $table->string('reason', 20);
                $table->text('text')->nullable();
                $table->text('content')->nullable();
                $table->unsignedBigInteger('content_id')->nullable();
                $table->boolean('is_season')->default(false);
                $table->string('action', 20)->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamp('closed_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('reports');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['banned_until', 'ban_reason']));
    }
};
