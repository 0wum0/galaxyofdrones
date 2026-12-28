<?php

use App\Support\Drones;
use Carbon\Carbon;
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
        if (! Schema::hasColumn('units', 'ability')) {
            Schema::table('units', function (Blueprint $table) {
                $table->string('ability', 20)->nullable();
            });
        }

        $existing = DB::table('units')->pluck('name')->map(fn ($name) => json_decode($name, true)['en'] ?? null);

        // A new game gets all units from the seeder.
        if ($existing->isEmpty()) {
            return;
        }

        $now = Carbon::now();
        $sortOrder = (int) DB::table('units')->max('sort_order');

        foreach (Drones::rows() as $row) {
            if ($existing->contains($row['name']['en'])) {
                continue;
            }

            DB::table('units')->insert([
                'name' => json_encode($row['name']),
                'description' => json_encode($row['description']),
                'sort_order' => ++$sortOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $row);
        }

        $this->unlock();
    }

    /**
     * The players who already play get the unlocked drones too.
     */
    protected function unlock()
    {
        foreach (DB::table('units')->where('is_unlocked', true)->whereNotNull('ability')->pluck('id') as $id) {
            DB::table('unit_user')->where('unit_id', $id)->update(['is_researched' => true]);

            DB::table('users')
                ->whereNotNull('started_at')
                ->whereNotIn('id', DB::table('unit_user')->where('unit_id', $id)->select('user_id'))
                ->orderBy('id')
                ->pluck('id')
                ->chunk(500)
                ->each(fn ($userIds) => DB::table('unit_user')->insert($userIds->map(fn ($userId) => [
                    'user_id' => $userId, 'unit_id' => $id, 'is_researched' => true, 'quantity' => 0,
                ])->values()->all()));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        DB::table('units')->whereIn('sprite_id', range(9, 19))->delete();

        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn('ability');
        });
    }
};
