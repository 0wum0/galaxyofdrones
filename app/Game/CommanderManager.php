<?php

namespace App\Game;

use App\Models\Commander;
use App\Models\Movement;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The commanders are figures with their own abilities. The player finds them
 * with traces, which every adventure brings, and lets them lead a fleet.
 */
class CommanderManager
{
    const ATTACK = 'attack';
    const DEFENSE = 'defense';
    const SPEED = 'speed';
    const CAPACITY = 'capacity';
    const DETECTION = 'detection';

    /**
     * Fewer lost drones after a battle which was not lost completely.
     */
    const RESCUE = 'rescue';

    /**
     * More damage against pirates and bosses.
     */
    const HUNT = 'hunt';

    /**
     * The first level and every next one, in percent.
     */
    const ABILITIES = [
        self::ATTACK => [5, 1],
        self::DEFENSE => [5, 1],
        self::SPEED => [5, 1.5],
        self::CAPACITY => [10, 2],
        self::DETECTION => [10, 3],
        self::RESCUE => [6, 1.5],
        self::HUNT => [8, 2],
    ];

    /**
     * The symbols of the abilities.
     */
    const ICONS = [
        self::ATTACK => 'fa-crosshairs',
        self::DEFENSE => 'fa-shield-alt',
        self::SPEED => 'fa-tachometer-alt',
        self::CAPACITY => 'fa-box-open',
        self::DETECTION => 'fa-satellite-dish',
        self::RESCUE => 'fa-medkit',
        self::HUNT => 'fa-skull-crossbones',
    ];

    /**
     * The abilities which change the values of the drones.
     */
    const UNIT_ABILITIES = [self::ATTACK, self::DEFENSE, self::SPEED, self::CAPACITY, self::DETECTION];

    /**
     * rarity: [traces, factor of the abilities]
     */
    const RARITIES = [
        'common' => [40, 1],
        'rare' => [100, 1.2],
        'legendary' => [250, 1.5],
    ];

    /**
     * type: [rarity, first ability, second ability]
     */
    const COMMANDERS = [
        'falk' => ['common', self::SPEED, self::ATTACK],
        'zara' => ['common', self::CAPACITY, self::SPEED],
        'iris' => ['common', self::RESCUE, self::DEFENSE],
        'nova' => ['rare', self::ATTACK, self::RESCUE],
        'brom' => ['rare', self::DEFENSE, self::RESCUE],
        'kobalt' => ['rare', self::DETECTION, self::SPEED],
        'jade' => ['rare', self::HUNT, self::ATTACK],
        'orion' => ['legendary', self::ATTACK, self::DEFENSE],
    ];

    const MAX_LEVEL = 10;

    /**
     * From this level on the second ability works, half as strong as the first one.
     */
    const SECOND_LEVEL = 5;

    /**
     * The traces of an adventure.
     */
    const TRACES = [
        TaskManager::LOGIN => 2,
        TaskManager::MISSION => 1,
        TaskManager::EXPEDITION => 3,
        TaskManager::PIRATE => 4,
        TaskManager::CAMPAIGN => 8,
        TaskManager::BOSS => 10,
    ];

    /**
     * The experience which one trace is worth in the training.
     */
    const TRAINING = 10;

    /**
     * How much of the fight counts for the experience of the winner and the loser.
     */
    const EXPERIENCE = [true => [10, 40], false => [5, 15]];

    /**
     * Is it possible to have commanders?
     *
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.commander.is_enabled');
    }

    /**
     * Get everything for the window.
     *
     * @return array
     */
    public function state(User $user)
    {
        $commanders = Commander::with('movement.end', 'movement.guarded')->where('user_id', $user->id)->get()->keyBy('type');
        $isFirst = $commanders->isEmpty();

        return [
            'traces' => (int) $user->newQuery()->whereKey($user->id)->value('commander_traces'),
            'is_first' => $isFirst,
            'commanders' => collect(static::COMMANDERS)
                ->map(fn ($values, $type) => $this->transform($type, $commanders->get($type), $isFirst))
                ->values(),
        ];
    }

    /**
     * @return array
     */
    protected function transform($type, ?Commander $commander, $isFirst)
    {
        [$rarity, $first, $second] = static::COMMANDERS[$type];
        $level = $commander ? static::level($commander->experience) : 1;
        $texts = trans("messages.commander.figures.{$type}");
        $movement = $commander?->movement;

        return [
            'id' => $commander?->id,
            'type' => $type,
            'image' => NewsManager::image("commander-{$type}"),
            'name' => $texts['name'],
            'title' => $texts['title'],
            'text' => $texts['text'],
            'voices' => ['hello' => $texts['hello'], 'go' => $texts['go'], 'up' => $texts['up']],
            'rarity' => $rarity,
            'cost' => $this->cost($type, $isFirst),
            'level' => $level,
            'progress' => $commander ? static::progress($commander->experience) : 0,
            'next' => $commander && $level < static::MAX_LEVEL ? static::threshold($level + 1) - $commander->experience : 0,
            'abilities' => array_map(fn ($ability, $isSecond) => [
                'type' => $ability,
                'value' => $this->value($type, $ability, $isSecond ? max($level, static::SECOND_LEVEL) : $level),
                'is_active' => ! $isSecond || $level >= static::SECOND_LEVEL,
            ], [$first, $second], [false, true]),
            'effects' => (object) ($commander ? $this->effects($commander) : []),
            'rest' => $commander?->isResting() ? (int) ceil(Carbon::now()->diffInSeconds($commander->rests_until, true)) : 0,
            'fleet' => $movement ? [
                'id' => $movement->id,
                'to' => ($movement->guarded ?: $movement->end)?->display_name,
                'remaining' => $movement->is_joined ? 0 : $movement->remaining,
            ] : null,
        ];
    }

    /**
     * The first commander is a present.
     *
     * @return int
     */
    protected function cost($type, $isFirst)
    {
        [$rarity] = static::COMMANDERS[$type];

        return $isFirst && $rarity === 'common' ? 0 : static::RARITIES[$rarity][0];
    }

    /**
     * Get the experience which is necessary for the level.
     *
     * @return int
     */
    public static function threshold($level)
    {
        return 50 * $level * ($level - 1);
    }

    /**
     * @return int
     */
    public static function level($experience)
    {
        $level = 1;

        while ($level < static::MAX_LEVEL && $experience >= static::threshold($level + 1)) {
            $level++;
        }

        return $level;
    }

    /**
     * Get the way to the next level in percent.
     *
     * @return int
     */
    protected static function progress($experience)
    {
        $level = static::level($experience);

        if ($level >= static::MAX_LEVEL) {
            return 100;
        }

        $start = static::threshold($level);

        return (int) floor(100 * ($experience - $start) / (static::threshold($level + 1) - $start));
    }

    /**
     * Get the strength of an ability in percent.
     *
     * @return float
     */
    protected function value($type, $ability, $level)
    {
        [$rarity, $first] = static::COMMANDERS[$type];
        [$base, $step] = static::ABILITIES[$ability];
        $value = ($base + $step * ($level - 1)) * static::RARITIES[$rarity][1];

        return round($ability === $first ? $value : $value / 2, 1);
    }

    /**
     * Get the abilities which work, in percent.
     *
     * @return array
     */
    public function effects(Commander $commander)
    {
        // The figure could have been removed from the game.
        if (! $this->isEnabled() || ! isset(static::COMMANDERS[$commander->type])) {
            return [];
        }

        $level = static::level($commander->experience);
        $abilities = array_slice(static::COMMANDERS[$commander->type], 1, $level >= static::SECOND_LEVEL ? 2 : 1);

        return array_combine($abilities, array_map(fn ($ability) => $this->value($commander->type, $ability, $level), $abilities));
    }

    /**
     * Get an ability of the leader of the fleet as a share, for example 0.12.
     *
     * @return float
     */
    public function bonus(Movement $movement, $ability)
    {
        return $movement->commander ? ($this->effects($movement->commander)[$ability] ?? 0) / 100 : 0;
    }

    /**
     * Give the units the values of their leader. The technologies have to be there already.
     *
     * @param iterable|Unit[] $units
     */
    public function lead(?Commander $commander, iterable $units)
    {
        $effects = $commander ? array_intersect_key($this->effects($commander), array_flip(static::UNIT_ABILITIES)) : [];

        foreach ($effects ? $units : [] as $unit) {
            $unit->strengthen(array_map(fn ($value) => 1 + $value / 100, $effects));
        }
    }

    /**
     * Get the commander who should lead the fleet which the player is sending
     * right now.
     *
     * @return Commander|null
     */
    public function chosen(?User $user)
    {
        $request = request();
        $id = $request->input('commander_id');

        // The movements of others and of the cronjob have no request.
        if (! $id || ! is_numeric($id) || ! $this->isEnabled() || ! $user || $request->user()?->id !== $user->id || $request->attributes->get('has_commander')) {
            return null;
        }

        $commander = Commander::where('user_id', $user->id)->find($id);

        if (! $commander || $commander->isResting() || Movement::whereKey($commander->movement_id)->exists()) {
            $this->fail('busy');
        }

        return $commander;
    }

    /**
     * The fleet has started. The chosen commander is on board.
     */
    public function board(Movement $movement)
    {
        if (! $commander = $this->chosen($movement->user)) {
            return;
        }

        // Two fleets at the same moment cannot have the same leader.
        $isFree = Commander::whereKey($commander->id)
            ->where(fn ($query) => $commander->movement_id
                ? $query->where('movement_id', $commander->movement_id)
                : $query->whereNull('movement_id'))
            ->update(['movement_id' => $movement->id]);

        if (! $isFree) {
            $this->fail('busy');
        }

        request()->attributes->set('has_commander', true);
        $movement->unsetRelation('commander');
    }

    /**
     * The commander changes to the fleet which flies home.
     */
    public function follow(Movement $movement, Movement $return)
    {
        Commander::where('movement_id', $movement->id)->update(['movement_id' => $return->id]);
        $movement->unsetRelation('commander');
    }

    /**
     * The fleet has fought.
     *
     * @param float $strength the strength of the other side compared with the own one
     * @param bool $isLost is the whole fleet destroyed?
     */
    public function fought(Movement $movement, $strength, $isWon, $isLost)
    {
        if (! $this->isEnabled() || ! $commander = Commander::where('movement_id', $movement->id)->first()) {
            return;
        }

        [$min, $max] = static::EXPERIENCE[$isWon];

        // The escape capsule needs some time.
        if ($isLost) {
            $commander->rests_until = Carbon::now()->addHours((int) config('game.commander.rest_hours'));
        }

        // Nobody learns much from a fight against a weak opponent.
        $this->teach($commander, (int) round(
            ($min + ($max - $min) * max(0, min(1, $strength * 2)))
                * app(TechnologyManager::class)->factor($commander->user, TechnologyManager::ACADEMY)
        ));
    }

    /**
     * Give the commander experience.
     */
    protected function teach(Commander $commander, $experience, $isPresent = false)
    {
        $level = static::level($commander->experience);
        $commander->experience += $experience;
        $commander->save();
        $newLevel = static::level($commander->experience);

        // In the window the player sees it anyway.
        if ($newLevel > $level && ! $isPresent) {
            app(CelebrationManager::class)->commander($commander->user, $commander->type, $newLevel);
        }
    }

    /**
     * An adventure of the player brings traces of new commanders.
     */
    public function track(User $user, $type)
    {
        $traces = (int) round((static::TRACES[$type] ?? 0) * config('game.commander.trace_factor'));

        if ($traces > 0 && $this->isEnabled() && ! $user->is_bot) {
            User::whereKey($user->id)->increment('commander_traces', $traces);
        }
    }

    /**
     * A new commander joins the player.
     */
    public function recruit(User $user, $type)
    {
        abort_unless($this->isEnabled() && isset(static::COMMANDERS[$type]), 404);

        DB::transaction(function () use ($user, $type) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $types = Commander::where('user_id', $user->id)->pluck('type');

            if ($types->contains($type)) {
                $this->fail('known');
            }

            $this->pay($user, $this->cost($type, $types->isEmpty()));
            Commander::create(['user_id' => $user->id, 'type' => $type]);
        });
    }

    /**
     * Turn traces into experience, just as many as necessary for the next level.
     */
    public function train(User $user, $type)
    {
        abort_unless($this->isEnabled(), 404);

        DB::transaction(function () use ($user, $type) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $commander = Commander::where('user_id', $user->id)->where('type', $type)->lockForUpdate()->firstOrFail();
            $level = static::level($commander->experience);

            if ($level >= static::MAX_LEVEL) {
                $this->fail('max_level');
            }

            $needed = (int) ceil((static::threshold($level + 1) - $commander->experience) / static::TRAINING);
            $traces = min($needed, $user->commander_traces);

            $this->pay($user, max(1, $traces));
            $this->teach($commander, $traces * static::TRAINING, true);
        });
    }

    protected function pay(User $user, $traces)
    {
        if ($user->commander_traces < $traces) {
            $this->fail('no_traces');
        }

        User::whereKey($user->id)->decrement('commander_traces', $traces);
    }

    /**
     * Get the portrait for the lists of the fleets.
     *
     * @return array|null
     */
    public function portrait(?Commander $commander)
    {
        return $commander && isset(static::COMMANDERS[$commander->type]) ? [
            'name' => trans("messages.commander.figures.{$commander->type}.name"),
            'level' => static::level($commander->experience),
            'image' => NewsManager::image("commander-{$commander->type}"),
        ] : null;
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['commander' => trans("messages.commander.error.{$error}")]);
    }
}
