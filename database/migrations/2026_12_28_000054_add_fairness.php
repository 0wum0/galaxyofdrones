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
        if (Schema::hasColumn('users', 'protected_until')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('protected_until')->nullable();
            $table->unsignedBigInteger('bounty')->default(0)->index();
            $table->timestamp('bounty_raised_at')->nullable();
            $table->unsignedBigInteger('fleet_supply')->default(0);
            $table->unsignedBigInteger('upkeep_rate')->default(0);
        });

        // The players who have just started get the protection too.
        DB::table('users')
            ->where('is_bot', false)
            ->where('started_at', '>', now()->subDays(14))
            ->orderBy('id')
            ->each(fn ($user) => DB::table('users')->where('id', $user->id)->update([
                'protected_until' => Illuminate\Support\Carbon::parse($user->started_at)->addDays(14),
            ]));
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['bounty']);
            $table->dropColumn(['protected_until', 'bounty', 'bounty_raised_at', 'fleet_supply', 'upkeep_rate']);
        });
    }
};
