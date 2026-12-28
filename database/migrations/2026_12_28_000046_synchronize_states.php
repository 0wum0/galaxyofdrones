<?php

use App\Game\StateManager;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration {
    /**
     * The saved energy production of the players did not contain the last
     * change of their planets.
     */
    public function up()
    {
        app(StateManager::class)->syncAll();

        if (User::whereKey(User::ADMIN_ID)->where('is_admin', false)->exists()) {
            Log::warning('Spieler 1 hat keine Administrator-Berechtigung, das Admin-Panel ist deshalb gesperrt.');
        }
    }

    /**
     * There is nothing to undo.
     */
    public function down()
    {
    }
};
