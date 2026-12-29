<?php

use App\Models\Season;
use App\Support\Universe;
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
        // A running season has its own copy of the tables.
        foreach (['', Universe::PREFIX] as $prefix) {
            $this->extend($prefix);
        }

        $this->createAlliance();

        // The season has its own members, wishes and gifts.
        if (! Universe::isSeason() && $season = Season::running()) {
            Universe::inSeason($season, fn () => $this->createAlliance());
        }

        // Where an account was used. The address can not be read out of it.
        $this->table('account_traces', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('hash', 32)->index();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable()->index();
            $table->unique(['user_id', 'kind', 'hash']);
        });

        $this->table('cheat_cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->string('status', 20)->default('open')->index();
            $table->unsignedInteger('told_score')->default(0);
            $table->timestamp('told_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedInteger('decided_by')->nullable();
            $table->string('action', 20)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        $this->table('cheat_signals', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('other_id')->nullable();
            $table->foreign('other_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('rule', 20);
            $table->unsignedSmallInteger('points');
            $table->unsignedInteger('count')->default(1);
            $table->boolean('is_season')->default(false);
            $table->text('data')->nullable();
            // A decided signal does not count anymore.
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'closed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        foreach (['cheat_signals', 'cheat_cases', 'account_traces', 'alliance_wishes', 'alliance_transfers'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('player_days', fn (Blueprint $table) => $table->dropColumn(['seconds', 'actions', 'hours', 'action_hours', 'device']));
        Schema::table('movements', fn (Blueprint $table) => $table->dropIndex(['guarded_id']));
        Schema::table('movements', fn (Blueprint $table) => $table->dropColumn('guarded_id'));
        Schema::table('alliances', fn (Blueprint $table) => $table->dropColumn(['logo', 'energy', 'notice', 'alert_until']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['avatar', 'play_seconds']));
    }

    protected function createAlliance()
    {
        // Everything the members of an alliance have given each other.
        $this->table('alliance_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sender_id')->nullable();
            $table->foreign('sender_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('recipient_id')->nullable();
            $table->foreign('recipient_id')->references('id')->on('users')->nullOnDelete();
            $table->string('kind', 20);
            // The value in energy, also for goods and ships.
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });

        $this->table('alliance_wishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('energy');
            $table->unsignedBigInteger('received')->default(0);
            $table->string('text', 200)->nullable();
            $table->timestamps();
        });
    }

    protected function extend($prefix)
    {
        $this->columns("{$prefix}users", [
            'avatar' => fn (Blueprint $table) => $table->string('avatar', 60)->nullable(),
            'play_seconds' => fn (Blueprint $table) => $table->unsignedBigInteger('play_seconds')->default(0),
        ]);

        $this->columns("{$prefix}alliances", [
            'logo' => fn (Blueprint $table) => $table->string('logo', 60)->nullable(),
            'energy' => fn (Blueprint $table) => $table->unsignedBigInteger('energy')->default(0),
            'notice' => fn (Blueprint $table) => $table->string('notice', 500)->nullable(),
            'alert_until' => fn (Blueprint $table) => $table->timestamp('alert_until')->nullable(),
        ]);

        $this->columns("{$prefix}movements", [
            // The planet of the ally where the fleet is stationed.
            'guarded_id' => fn (Blueprint $table) => $table->unsignedInteger('guarded_id')->nullable()->index(),
        ]);

        $this->columns("{$prefix}player_days", [
            'seconds' => fn (Blueprint $table) => $table->unsignedInteger('seconds')->default(0),
            'actions' => fn (Blueprint $table) => $table->unsignedInteger('actions')->default(0),
            // One bit for every hour of the day.
            'hours' => fn (Blueprint $table) => $table->unsignedInteger('hours')->default(0),
            'action_hours' => fn (Blueprint $table) => $table->unsignedInteger('action_hours')->default(0),
            'device' => fn (Blueprint $table) => $table->string('device', 10)->nullable(),
        ]);
    }

    protected function columns($table, array $columns)
    {
        foreach ($columns as $name => $callback) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $name)) {
                Schema::table($table, $callback);
            }
        }
    }

    protected function table($name, callable $callback)
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $callback);
        }
    }
};
