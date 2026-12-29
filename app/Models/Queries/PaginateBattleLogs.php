<?php

namespace App\Models\Queries;

use App\Models\BattleLog;
use Illuminate\Database\Eloquent\Builder;

trait PaginateBattleLogs
{
    /**
     * Get the battle logs the player can see.
     *
     * @return Builder|BattleLog
     */
    public function battleLogs()
    {
        return BattleLog::where(function (Builder $query) {
            $query->where('attacker_id', $this->id)
                ->orWhere(function (Builder $query) {
                    $query->where('defender_id', $this->id)
                        ->where('type', '!=', BattleLog::TYPE_SCOUT);
                })
                ->orWhere(function (Builder $query) {
                    $query->where('defender_id', $this->id)
                        ->where('type', BattleLog::TYPE_SCOUT)
                        ->where('winner', BattleLog::WINNER_DEFENDER);
                });
        });
    }

    /**
     * Paginate the battle logs.
     *
     * @param bool|null $isScout only the reports of the scouts or only the others
     * @param int $perPage
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|BattleLog[]
     */
    public function paginateBattleLogs($isScout = null, $perPage = 10)
    {
        return $this->battleLogs()
            ->when($isScout !== null, fn ($query) => $query->where('type', $isScout ? '=' : '!=', BattleLog::TYPE_SCOUT))
            ->with('start', 'end', 'attacker', 'defender', 'resources', 'buildings', 'attackerUnits', 'defenderUnits', 'stories')
            ->with(['shares' => fn ($query) => $query->where('user_id', $this->id)])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }
}
