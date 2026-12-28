<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\Enemy;
use App\Models\Movement;
use App\Notifications\BattleLogCreated;

class BattleManager
{
    /**
     * Create log.
     *
     * @param bool $winner
     *
     * @return BattleLog
     */
    public function createLog(Movement $movement, $winner = null, ?Enemy $enemy = null, $damage = null)
    {
        $battleLog = BattleLog::create([
            'attacker_id' => $movement->start->user_id,
            'defender_id' => $movement->end->user_id,
            'start_id' => $movement->start_id,
            'end_id' => $movement->end_id,
            'start_name' => $movement->start->display_name,
            'end_name' => $movement->end->display_name,
            'type' => $movement->type,
            'winner' => $winner ?: BattleLog::WINNER_ATTACKER,
            'enemy_type' => $enemy?->type,
            'enemy_level' => $enemy?->level,
            'enemy_damage' => $damage,
            'enemy_health' => $enemy?->health,
        ]);

        $this->notify($battleLog);

        return $battleLog;
    }

    /**
     * Notify the players.
     */
    public function notify(BattleLog $battleLog)
    {
        $isScout = $battleLog->type == BattleLog::TYPE_SCOUT;
        $isDefended = $battleLog->winner == BattleLog::WINNER_DEFENDER;
        $pushManager = app(PushManager::class);

        $pushManager->battle($battleLog->attacker, true, ! $isDefended, $isScout, $battleLog->end_name);

        if ($battleLog->defender_id && (! $isScout || $isDefended)) {
            $pushManager->battle($battleLog->defender, false, $isDefended, $isScout, $battleLog->end_name);
        }

        if ($isScout) {
            $battleLog->attacker->notify(
                new BattleLogCreated($battleLog->id)
            );

            if ($battleLog->defender_id && $battleLog->winner == BattleLog::WINNER_DEFENDER) {
                $battleLog->defender->notify(
                    new BattleLogCreated($battleLog->id)
                );
            }
        } else {
            $battleLog->attacker->notify(
                new BattleLogCreated($battleLog->id)
            );

            if ($battleLog->defender_id) {
                $battleLog->defender->notify(
                    new BattleLogCreated($battleLog->id)
                );
            }
        }
    }
}
