<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The old and the new values. The way to the second planet was the biggest
     * hurdle for new players.
     */
    const VALUES = [
        'research_cost' => [20563, 12000],
        'research_time' => [41126, 21600],
        'train_cost' => [31200, 18000],
        'train_time' => [10800, 7200],
    ];

    /**
     * Run the migrations.
     */
    public function up()
    {
        $this->change(0, 1);
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        $this->change(1, 0);
    }

    /**
     * The values which were changed in the admin panel stay as they are.
     */
    protected function change($from, $to)
    {
        foreach (static::VALUES as $column => $values) {
            DB::table('units')->where('type', 4)->where($column, $values[$from])->update([$column => $values[$to]]);
        }
    }
};
