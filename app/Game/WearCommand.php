<?php

namespace App\Game;

use App\Models\AllianceMessage;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BattleLogCreated;
use App\Support\Appearance;
use Illuminate\Support\Collection;

/**
 * The parts of the game which the watch only loads when somebody opens them.
 */
class WearCommand
{
    const LIST_LIMIT = 10;

    const STORY = ['result', 'loot', 'buildings'];

    protected $images;

    public function __construct(
        protected BattleReporter $reporter,
        protected MailboxManager $mailboxManager,
        protected QueueManager $queueManager,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * The last fights, the newest first.
     *
     * @return Collection
     */
    public function battles(User $user)
    {
        $new = $this->mailboxManager->read($user, MailboxManager::BATTLES, BattleLogCreated::class);

        return collect($user->paginateBattleLogs(false, static::LIST_LIMIT)->items())->map(function (BattleLog $battleLog) use ($user, $new) {
            $isAttack = $battleLog->attacker_id == $user->id;
            $defender = $this->reporter->defenderName($battleLog);
            $report = $this->reporter->report($battleLog, $user, $defender);
            $sides = [$battleLog->attackerUnits, $battleLog->defenderUnits];
            [$own, $foes] = $isAttack ? $sides : array_reverse($sides);

            return [
                'id' => $battleLog->id,
                'is_new' => in_array($battleLog->id, $new),
                'is_won' => $isAttack === ($battleLog->winner == BattleLog::WINNER_ATTACKER),
                'is_attack' => $isAttack,
                'enemy' => $isAttack ? $defender : $battleLog->attacker->username,
                'place' => $battleLog->end_name,
                'seconds' => (int) $battleLog->created_at->diffInSeconds(now(), true),
                'text' => collect($report['entries'])->whereIn('phase', static::STORY)->pluck('text')->implode(' '),
                'own' => $this->units($own),
                'foes' => $this->units($foes),
                'loot' => $battleLog->resources->toBase()
                    ->map(fn ($resource) => [
                        'image' => $this->image('resource', $resource->id),
                        'name' => $resource->translation('name'),
                        'quantity' => (int) $resource->pivot->losses,
                    ])->where('quantity', '>', 0)->values(),
            ];
        });
    }

    protected function units(Collection $units)
    {
        return $units->toBase()->map(fn (Unit $unit) => [
            'image' => $this->image('unit', $unit->id),
            'name' => $unit->translation('name'),
            'quantity' => (int) $unit->pivot->quantity,
            'losses' => (int) $unit->pivot->losses,
        ])->values();
    }

    /**
     * All places which build drones.
     *
     * @return Collection
     */
    public function yards(User $user)
    {
        return Grid::whereIn('planet_id', Planet::where('user_id', $user->id)->select('id'))
            ->whereHas('building', fn ($query) => $query->where('type', Building::TYPE_TRAINER))
            ->with('building', 'planet', 'training.unit')
            ->get()
            ->toBase()
            ->map(fn (Grid $grid) => [
                'id' => $grid->id,
                'image' => $this->image('building', $grid->building_id),
                'name' => $grid->building->translation('name'),
                'level' => (int) $grid->level,
                'planet' => $grid->planet->display_name,
                'remaining' => $grid->training?->remaining,
                'text' => $grid->training ? "{$grid->training->quantity} × {$grid->training->unit->translation('name')}" : null,
            ])
            ->sortBy([['remaining', 'asc'], ['planet', 'asc']])
            ->values();
    }

    /**
     * What one of them can build.
     *
     * @return array
     */
    public function yard(Grid $grid)
    {
        $units = $grid->trainingUnits();
        $queue = $this->queueManager->trainingState($grid);
        $free = max(0, (int) $grid->planet->free_supply);

        return [
            'id' => $grid->id,
            'name' => $grid->building->translation('name'),
            'planet' => $grid->planet->display_name,
            'remaining' => $grid->training?->remaining,
            'text' => $grid->training ? "{$grid->training->quantity} × {$grid->training->unit->translation('name')}" : null,
            'queue' => count($queue['queue']),
            'is_full' => $queue['is_queue_full'],
            'supply' => $free,
            'units' => $units->toBase()->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'image' => $this->image('unit', $unit->id),
                'name' => $unit->translation('name'),
                'cost' => (int) $unit->train_cost,
                'time' => (int) $unit->train_time,
                'supply' => (int) $unit->supply,
            ])->values(),
        ];
    }

    /**
     * What can be researched right now.
     *
     * @return array
     */
    public function technologies(User $user)
    {
        return array_map(fn ($item) => [
            'type' => $item['type'],
            'name' => $item['name'],
            'level' => $item['level'],
            'text' => $item['next_effect'],
            'cost' => (int) $item['cost'],
            'time' => (int) $item['time'],
        ], $this->technologyManager->available($user));
    }

    /**
     * The alliance for the start screen.
     *
     * @return array|null
     */
    public function alliance(User $user)
    {
        return ! $user->alliance_id ? null : [
            'name' => $user->alliance->name,
            'unread' => AllianceMessage::where('alliance_id', $user->alliance_id)
                ->where('id', '>', $user->alliance_read_id)
                ->whereNull('event')
                ->count(),
        ];
    }

    /**
     * New units and resources use the picture of an original one.
     */
    protected function image($type, $id)
    {
        $this->images ??= Appearance::map();

        return (int) ($this->images[$type]->{$id} ?? $id);
    }
}
