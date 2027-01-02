<?php

use App\Models\Planet;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The team gets its own things on all of its planets. What somebody has
     * bought can be placed again at any time.
     */
    public function up()
    {
        Planet::whereIn('user_id', array_keys(User::teamRanks()))->toBase()->update(['decor' => null]);
    }

    public function down()
    {
        //
    }
};
