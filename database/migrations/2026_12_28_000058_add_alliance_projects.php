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
        $this->table('megastructures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedTinyInteger('level')->default(0);
            // The donations for the next level.
            $table->unsignedBigInteger('energy')->default(0);
            $table->unsignedBigInteger('material')->default(0);
            $table->timestamps();
            $table->unique(['alliance_id', 'type']);
        });

        $this->table('alliance_donations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('energy')->default(0);
            $table->unsignedBigInteger('material')->default(0);
            $table->timestamps();
            $table->unique(['alliance_id', 'user_id']);
        });

        $this->table('invasions', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('state')->default(0);
            $table->unsignedSmallInteger('nest_count')->default(0);
            $table->unsignedSmallInteger('defeated_count')->default(0);
            $table->dateTime('ended_at')->index();
            $table->timestamps();
        });

        $this->table('invasion_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invasion_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreignId('alliance_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('damage')->default(0);
            $table->timestamps();
            $table->unique(['invasion_id', 'user_id']);
        });

        $this->table('council_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('laws');
            $table->string('law', 20)->nullable();
            $table->dateTime('voting_ended_at');
            $table->dateTime('counted_at')->nullable();
            $table->dateTime('ended_at');
            $table->timestamps();
        });

        $this->table('council_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('council_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alliance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('law', 20);
            $table->timestamps();
            $table->unique(['council_session_id', 'alliance_id']);
        });

        if (! Schema::hasColumn('enemies', 'invasion_id')) {
            Schema::table('enemies', function (Blueprint $table) {
                $table->unsignedBigInteger('invasion_id')->nullable()->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('enemies', function (Blueprint $table) {
            $table->dropIndex(['invasion_id']);
        });

        Schema::table('enemies', function (Blueprint $table) {
            $table->dropColumn('invasion_id');
        });

        foreach (['council_votes', 'council_sessions', 'invasion_scores', 'invasions', 'alliance_donations', 'megastructures'] as $name) {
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
