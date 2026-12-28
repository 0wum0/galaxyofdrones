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
        $this->table('unit_designs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('unit_id');
            $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
            $table->string('slot_1', 20)->nullable();
            $table->string('slot_2', 20)->nullable();
            $table->string('slot_3', 20)->nullable();
            $table->dateTime('changed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'unit_id']);
        });

        $this->table('listening_posts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('planet_id');
            $table->foreign('planet_id')->references('id')->on('planets')->cascadeOnDelete();
            // The owner of the planet when the post was hidden.
            $table->unsignedInteger('target_id');
            $table->foreign('target_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('strength')->default(0);
            $table->boolean('is_found')->default(false);
            // How the target changes the reports.
            $table->string('mode', 20)->nullable();
            $table->dateTime('report_at')->index();
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->unique(['user_id', 'planet_id']);
        });

        $this->table('listening_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listening_post_id')->constrained()->cascadeOnDelete();
            $table->text('data');
            $table->boolean('is_fake')->default(false);
            $table->string('verdict', 20)->nullable();
            $table->timestamps();
        });

        if (! Schema::hasColumn('movements', 'has_post')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->boolean('has_post')->default(false);
            });
        }

        if (! Schema::hasColumn('users', 'swept_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dateTime('swept_at')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropColumn('has_post');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('swept_at');
        });

        foreach (['listening_reports', 'listening_posts', 'unit_designs'] as $name) {
            Schema::dropIfExists($name);
        }
    }

    protected function table($name, Closure $callback)
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $callback);
        }
    }
};
