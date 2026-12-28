<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        // Every step is skipped if it already exists, so an aborted migration can be repeated.
        $this->create('alliances', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            $table->string('tag', 5)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        $this->create('alliance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $this->user($table);
            $table->boolean('is_invitation')->default(false);
            $table->timestamps();
            $table->unique(['alliance_id', 'user_id']);
        });

        $this->create('alliance_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('event', 20)->nullable();
            $table->text('message');
            $table->timestamps();
        });

        $this->create('user_activities', function (Blueprint $table) {
            $table->id();
            $this->user($table);
            $table->string('type', 20);
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });

        $this->create('daily_tasks', function (Blueprint $table) {
            $table->id();
            $this->user($table);
            $table->date('day');
            $table->string('type', 20);
            $table->unsignedBigInteger('target');
            $table->unsignedBigInteger('count')->default(0);
            $table->unsignedBigInteger('energy');
            $table->unsignedBigInteger('experience');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day', 'type']);
        });

        if (! Schema::hasColumn('users', 'tutorial_step')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedSmallInteger('tutorial_step')->default(0);
                $table->boolean('is_tutorial_hidden')->default(false);
                $table->unsignedInteger('login_streak')->default(0);
                $table->date('login_bonus_on')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'alliance_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedTinyInteger('alliance_role')->default(0);
                $table->timestamp('alliance_joined_at')->nullable();
                $table->unsignedBigInteger('alliance_read_id')->default(0);
                $table->foreignId('alliance_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['alliance_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'alliance_id', 'alliance_role', 'alliance_joined_at', 'alliance_read_id',
                'tutorial_step', 'is_tutorial_hidden', 'login_streak', 'login_bonus_on',
            ]);
        });

        foreach (['daily_tasks', 'user_activities', 'alliance_messages', 'alliance_requests', 'alliances'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function create($name, Closure $callback)
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $callback);
        }
    }

    protected function user(Blueprint $table)
    {
        $table->unsignedInteger('user_id');
        $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    }
};
