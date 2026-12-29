<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\Enemy;
use App\Models\EnemyDamage;
use App\Models\Invasion;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Titan;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use App\Support\Bounds;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The pirates and the bosses.
 */
class EnemyManager
{
    /**
     * The highest level of a boss.
     *
     * @var int
     */
    const MAX_BOSS_LEVEL = 20;

    /**
     * Pirates do not visit players who are away for more days.
     *
     * @var int
     */
    const ACTIVE_DAYS = 30;

    /**
     * The part of the damage that is needed to get solarion.
     *
     * @var float
     */
    const SOLARION_SHARE = 0.05;

    /**
     * The share of the units an attack costs, if the enemy is not weaker.
     *
     * @var array
     */
    const LOSS_RATE = [
        Enemy::TYPE_PIRATE => 0.4,
        Enemy::TYPE_BOSS => 0.25,
        Enemy::TYPE_SWARM => 0.3,
        Enemy::TYPE_CAMPAIGN => 0.25,
        // The titan is always stronger, and the players should come back.
        Enemy::TYPE_TITAN => 0.15,
    ];

    /**
     * How much stronger than pirates are the bosses of the chapters?
     */
    const CAMPAIGN_FACTORS = [1 => 1.5, 2 => 2, 3 => 3, 4 => 4, 5 => 6];

    public function __construct(protected BattleManager $battleManager)
    {
    }

    /**
     * Remove the old enemies and create new pirates.
     *
     * @return int
     */
    public function run($limit = 100)
    {
        Enemy::where('expires_at', '<=', Carbon::now())
            ->orWhereHas('planet', fn ($query) => $query->whereNotNull('user_id'))
            ->limit($limit)
            ->get()
            ->each(fn (Enemy $enemy) => $this->expire($enemy));

        if (! config('game.enemy.is_pirate_enabled')) {
            return 0;
        }

        return $this->activeUsers()
            ->where(fn ($query) => $query->whereNull('pirate_spawned_at')->orWhere(
                'pirate_spawned_at', '<=', Carbon::now()->subSeconds(config('game.enemy.pirate_interval'))
            ))
            ->orderBy('pirate_spawned_at')
            ->limit($limit)
            ->get()
            ->filter(fn (User $user) => $this->spawnPirate($user))
            ->count();
    }

    /**
     * Create new pirates for all players.
     *
     * @return int
     */
    public function spawnAll()
    {
        $count = 0;

        $this->activeUsers()->chunkById(200, function ($users) use (&$count) {
            foreach ($users as $user) {
                $count += $this->spawnPirate($user) ? 1 : 0;
            }
        });

        return $count;
    }

    /**
     * Create pirates near the capital of the player.
     *
     * @return Enemy|null
     */
    public function spawnPirate(User $user)
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $user->timestamps = false;
            $user->update(['pirate_spawned_at' => Carbon::now()]);

            $count = Enemy::where('user_id', $user->id)->where('type', Enemy::TYPE_PIRATE)->count();

            if ($count >= config('game.enemy.pirate_limit') || ! $user->capital) {
                return null;
            }

            $planet = $this->findPlanets($user->capital->x, $user->capital->y, 8)->shuffle()->first();

            if (! $planet) {
                return null;
            }

            $level = max(1, $user->level + mt_rand(-1, 1));
            $strength = $this->round(100 * $level ** 1.5);

            $enemy = $this->create($planet, [
                'type' => Enemy::TYPE_PIRATE,
                'level' => $level,
                'user_id' => $user->id,
                'expires_at' => Carbon::now()->addSeconds(config('game.enemy.pirate_lifetime')),
            ], $strength, 75 * $level, $level % 5 ? 0 : 1);

            $this->refresh($enemy);

            return $enemy;
        });
    }

    /**
     * Create a nest of the swarm near the capital of the player.
     *
     * @return Enemy|null
     */
    public function spawnNest(Invasion $invasion, User $user)
    {
        // Pirates are close, the swarm is behind them.
        $planets = $this->findPlanets($user->capital->x, $user->capital->y, 16);
        $planet = $planets->slice(4)->shuffle()->first() ?: $planets->last();

        if (! $planet) {
            return null;
        }

        $level = max(1, $user->level + mt_rand(0, 2));

        $enemy = $this->create($planet, [
            'type' => Enemy::TYPE_SWARM,
            'level' => $level,
            'user_id' => $user->id,
            'invasion_id' => $invasion->id,
            'expires_at' => $invasion->ended_at,
        ], $this->round(300 * $level ** 1.5), 150 * $level, 1);

        $this->refresh($enemy);

        return $enemy;
    }

    /**
     * Open a rift to the titan near the capital of the player.
     *
     * @return Enemy|null
     */
    public function spawnRift(Titan $titan, User $user)
    {
        $planet = $user->capital ? $this->findPlanets($user->capital->x, $user->capital->y, 4)->shuffle()->first() : null;

        if (! $planet) {
            return null;
        }

        $enemy = Enemy::create([
            'planet_id' => $planet->id,
            'type' => Enemy::TYPE_TITAN,
            'level' => $titan->level,
            'user_id' => $user->id,
            'titan_id' => $titan->id,
            'health' => $titan->health,
            'max_health' => $titan->max_health,
            'energy' => 0,
            'experience' => 0,
            'solarion' => 0,
            'expires_at' => $titan->ended_at,
        ]);

        $this->refresh($enemy);

        return $enemy;
    }

    /**
     * Create the boss of a chapter of the story near the capital of the player.
     *
     * @return Enemy
     */
    public function spawnCampaignBoss(User $user, $chapter)
    {
        $planet = $this->findPlanets($user->capital->x, $user->capital->y, 8)->shuffle()->first();

        if (! $planet) {
            throw ValidationException::withMessages(['boss' => trans('messages.enemy.no_planet')]);
        }

        // Like pirates it fits to the player, but every chapter is harder.
        $strength = $this->round(100 * max(1, $user->level) ** 1.5 * static::CAMPAIGN_FACTORS[$chapter]
            * config('game.campaign.strength_factor'));

        $enemy = $this->create($planet, [
            'type' => Enemy::TYPE_CAMPAIGN,
            'level' => $chapter,
            'user_id' => $user->id,
            'expires_at' => Carbon::now()->addSeconds(config('game.campaign.boss_lifetime')),
        ], $strength, 100 * $user->level, 0);

        $this->refresh($enemy);

        return $enemy;
    }

    /**
     * Call the boss of the alliance.
     *
     * @return Enemy
     */
    public function summonBoss(User $user, $level)
    {
        return DB::transaction(function () use ($user, $level) {
            $alliance = Alliance::whereKey($user->alliance_id)->lockForUpdate()->firstOrFail();

            if (! config('game.enemy.is_boss_enabled')
                || $level > $this->bossLevel($alliance)
                || Enemy::where('alliance_id', $alliance->id)->exists()
                || $this->bossReadyAt($alliance)?->isFuture()) {
                throw new BadRequestHttpException();
            }

            // The way should be fair for all members.
            $capitals = Planet::whereIn('id', $alliance->members()->where('is_bot', false)->select('capital_id'))->get(['x', 'y']);
            $planet = $this->findPlanets($capitals->avg('x'), $capitals->avg('y'), 1)->first();

            if (! $planet) {
                throw ValidationException::withMessages(['level' => trans('messages.enemy.no_planet')]);
            }

            $enemy = $this->create($planet, [
                'type' => Enemy::TYPE_BOSS,
                'level' => $level,
                'alliance_id' => $alliance->id,
                'expires_at' => Carbon::now()->addSeconds(config('game.enemy.boss_lifetime')),
            ], $this->bossStrength($level), 1000 * $level, 1 + intdiv($level, 5));

            $alliance->update(['boss_summoned_at' => Carbon::now()]);

            $this->log($enemy, $user, 'boss_summoned');
            $this->refresh($enemy);

            return $enemy;
        });
    }

    /**
     * Get the strength of a boss without the factor of the settings.
     *
     * @return int
     */
    public function bossStrength($level)
    {
        return $this->round(1000 * 1.8 ** ($level - 1));
    }

    /**
     * Get the highest boss level the alliance can call.
     *
     * @return int
     */
    public function bossLevel(Alliance $alliance)
    {
        return min(static::MAX_BOSS_LEVEL, $alliance->boss_level + 1);
    }

    /**
     * When can the alliance call the next boss?
     *
     * @return Carbon|null
     */
    public function bossReadyAt(Alliance $alliance)
    {
        return $alliance->boss_summoned_at?->copy()->addSeconds(config('game.enemy.boss_cooldown'));
    }

    /**
     * Fight against the enemy.
     *
     * @return BattleLog
     */
    public function attack(Movement $movement, Enemy $enemy, ?Collection $partners = null)
    {
        return DB::transaction(function () use ($movement, $enemy, $partners) {
            if ($enemy->isTitan()) {
                app(TitanManager::class)->lock($enemy);
            }

            $fleets = collect($partners)->push($movement);
            $attacks = $fleets->map(fn (Movement $fleet) => app(FleetManager::class)->strength($fleet, 'attack')
                * (1 + app(CommanderManager::class)->bonus($fleet, CommanderManager::HUNT)));
            $attack = (int) $attacks->sum();
            $total = min($attack, $enemy->health);
            $isDefeated = $total >= $enemy->health;

            // Like in the other battles a superior fleet loses less units.
            $lossRate = static::LOSS_RATE[$enemy->type]
                * min(1, ($enemy->health / max(1, $attack)) ** 1.5);

            $enemy->update(['health' => $enemy->health - $total]);

            if ($enemy->isTitan()) {
                app(TitanManager::class)->hit($enemy);
            }

            $battleLog = $this->battleManager->createLog(
                $movement, $isDefeated ? BattleLog::WINNER_ATTACKER : BattleLog::WINNER_DEFENDER, $enemy, $total
            );
            $units = [];
            $rest = $total;

            // Everybody gets the reward for the own part of the damage.
            foreach ($fleets as $i => $fleet) {
                $damage = $i == $fleets->count() - 1 ? $rest : min($rest, (int) round($total * $attacks[$i] / max(1, $attack)));
                $rest -= $damage;
                $rate = $isDefeated ? app(RepairManager::class)->rate(
                    $lossRate, $fleet->units->map(fn (Unit $unit) => [$unit, $unit->pivot->quantity]), $fleet
                ) : $lossRate;

                foreach ($fleet->units as $unit) {
                    $losses = $unit->pivot->quantity * $rate;
                    // Many tiny attacks should not be free.
                    $unit->pivot->losses = $isDefeated ? round($losses) : ceil($losses);
                    $units[$unit->id]['quantity'] = ($units[$unit->id]['quantity'] ?? 0) + $unit->pivot->quantity;
                    $units[$unit->id]['losses'] = ($units[$unit->id]['losses'] ?? 0) + $unit->pivot->losses;
                }

                if (! $damage) {
                    continue;
                }

                $record = $enemy->damages()->firstOrNew(['user_id' => $fleet->user_id]);
                $record->damage = (int) $record->damage + $damage;
                $record->save();

                if ($enemy->isSwarm()) {
                    app(InvasionManager::class)->score($enemy, $fleet->user, $damage);
                }

                if ($enemy->isTitan()) {
                    app(TitanManager::class)->score($enemy, $fleet->user, $damage);
                }
            }

            $fleets->each(fn (Movement $fleet) => app(CommanderManager::class)->fought(
                $fleet, $total / max(1, $enemy->max_health), $isDefeated, $lossRate >= 1
            ));

            foreach ($units as $unitId => $values) {
                $battleLog->attackerUnits()->attach($unitId, ['owner' => BattleLog::OWNER_ATTACKER] + $values);
            }

            if ($isDefeated && ! $enemy->isTitan()) {
                $this->defeat($enemy);
            }

            $this->refresh($enemy);

            return $battleLog;
        });
    }

    /**
     * Get the enemy on the planet. The row stays locked during the battle.
     *
     * @return Enemy|null
     */
    public function find(Planet $planet)
    {
        return Enemy::where('planet_id', $planet->id)
            ->where('expires_at', '>', Carbon::now())
            ->lockForUpdate()
            ->first();
    }

    /**
     * Get the enemies the player should know.
     *
     * @return Collection
     */
    public function findByUser(User $user)
    {
        return Enemy::where('expires_at', '>', Carbon::now())
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->when($user->alliance_id, fn ($query) => $query->orWhere('alliance_id', $user->alliance_id));
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Get the data of the enemy for the browser.
     *
     * @return array
     */
    public function transform(Enemy $enemy, User $user)
    {
        $damages = $enemy->damages()->with('user')->orderByDesc('damage')->orderBy('id')->get();
        $planet = $enemy->planet;
        $factor = app(EventManager::class)->factor(EventManager::HUNT) * (1 + app(CouncilManager::class)->bonus(CouncilManager::HUNT))
            * app(TechnologyManager::class)->factor($user, TechnologyManager::HUNT);

        return [
            'id' => $enemy->id,
            'is_boss' => $enemy->isBoss(),
            'is_swarm' => $enemy->isSwarm(),
            'is_campaign' => $enemy->isCampaign(),
            'is_titan' => $enemy->isTitan(),
            'name' => $enemy->name,
            'level' => $enemy->level,
            'health' => $enemy->isTitan() ? (int) $enemy->titan?->health : $enemy->health,
            'max_health' => $enemy->max_health,
            'alliance' => $enemy->alliance?->tag,
            'expires_at' => $enemy->expires_at->toDateTimeString(),
            'can_attack' => $enemy->isAttackableBy($user),
            'reward' => $enemy->isTitan() ? null : [
                'energy' => (int) round($enemy->energy * $factor),
                'experience' => (int) round($enemy->experience * $factor),
                'solarion' => $enemy->solarion,
            ],
            'fleet_count' => Movement::where('enemy_id', $enemy->id)->count(),
            'damages' => $damages->map(fn (EnemyDamage $damage) => [
                'username' => $damage->user->username,
                'damage' => $damage->damage,
                'is_own' => $damage->user_id == $user->id,
            ]),
            'planet' => [
                'id' => $planet->id,
                'resource_id' => $planet->resource_id,
                'name' => $planet->display_name,
                'x' => $planet->x,
                'y' => $planet->y,
                'travel_time' => $user->current->travelTimeTo($planet),
            ],
        ];
    }

    /**
     * Share the reward.
     */
    protected function defeat(Enemy $enemy)
    {
        $damages = $enemy->damages()->orderByDesc('damage')->orderBy('id')->get();
        $total = max(1, $damages->sum('damage'));
        $factor = app(EventManager::class)->factor(EventManager::HUNT) * (1 + app(CouncilManager::class)->bonus(CouncilManager::HUNT));

        // Always the same order, otherwise two battles could block each other.
        foreach ($damages->sortBy('user_id') as $damage) {
            $share = $damage->damage / $total;
            $hasSolarion = $enemy->isBoss() ? $share >= static::SOLARION_SHARE : $damage->is($damages->first());

            $user = User::whereKey($damage->user_id)->lockForUpdate()->first();
            $bonus = $share * $factor * app(TechnologyManager::class)->factor($user, TechnologyManager::HUNT);

            $reward = [
                'energy' => (int) round($enemy->energy * $bonus),
                'experience' => (int) round($enemy->experience * $bonus),
                'solarion' => $hasSolarion ? $enemy->solarion : 0,
            ];

            $user->update([
                'energy' => $user->energy + $reward['energy'],
                'last_energy_changed' => Carbon::now(),
                'experience' => $user->experience + $reward['experience'],
                'solarion' => $user->solarion + $reward['solarion'],
            ]);

            $this->notify($enemy, $user, $reward, $share);

            app(TaskManager::class)->track($user, match (true) {
                $enemy->isBoss() => TaskManager::BOSS,
                $enemy->isCampaign() => TaskManager::CAMPAIGN,
                default => TaskManager::PIRATE,
            });

            event(new UserUpdated($user->id));
        }

        if ($enemy->isBoss()) {
            $alliance = $enemy->alliance;

            if ($enemy->level > $alliance->boss_level) {
                $alliance->update(['boss_level' => $enemy->level]);
            }

            $this->log($enemy, null, 'boss_defeated');
            app(NewsManager::class)->boss($enemy, $alliance, $damages->count());
        }

        if ($enemy->isSwarm()) {
            Invasion::whereKey($enemy->invasion_id)->increment('defeated_count');
        }

        $enemy->delete();
    }

    /**
     * Tell the player about the reward.
     */
    protected function notify(Enemy $enemy, User $user, array $reward, $share)
    {
        if ($user->is_bot) {
            return;
        }

        $number = fn ($value) => number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');

        $message = Message::create([
            'recipient_id' => $user->id,
            'message' => trans('messages.enemy.message', [
                'name' => $enemy->name,
                'level' => $enemy->level,
                'share' => max(1, round($share * 100)),
                'energy' => $number($reward['energy']),
                'experience' => $number($reward['experience']),
            ]).($reward['solarion'] ? "\n".trans('messages.enemy.message_solarion', ['count' => $reward['solarion']]) : ''),
        ]);

        $user->notify(new MessageSended($message->id, false));

        if ($enemy->isBoss()) {
            app(CelebrationManager::class)->boss($user, $enemy->name);
        }
    }

    protected function expire(Enemy $enemy)
    {
        DB::transaction(function () use ($enemy) {
            if ($enemy->isBoss()) {
                $this->log($enemy, null, 'boss_fled');
            }

            // The planet has got an owner, so nobody can defeat this nest.
            if ($enemy->isSwarm() && $enemy->expires_at->isFuture()) {
                Invasion::whereKey($enemy->invasion_id)->decrement('nest_count');
            }

            $enemy->delete();
            $this->refresh($enemy);
        });
    }

    protected function create(Planet $planet, array $values, $strength, $experience, $solarion)
    {
        $factor = config('game.enemy.reward_factor');
        $health = max(1, (int) round($strength * config('game.enemy.strength_factor')));

        return Enemy::create($values + [
            'planet_id' => $planet->id,
            'health' => $health,
            'max_health' => $health,
            'energy' => (int) round(4 * $strength * $factor),
            'experience' => (int) round($experience * $factor),
            'solarion' => $solarion,
        ]);
    }

    /**
     * Get the players the enemies are interested in.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function activeUsers()
    {
        return User::where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS));
    }

    /**
     * Find the nearest free planets.
     *
     * @return Collection
     */
    protected function findPlanets($x, $y, $count)
    {
        $planets = collect();

        for ($radius = 256; $radius <= Generator::SIZE * 2 && $planets->count() < $count; $radius *= 2) {
            $planets = Planet::inBounds(new Bounds($x - $radius, $y - $radius, $x + $radius, $y + $radius))
                ->whereNull('user_id')
                ->whereKeyNot(Universe::season()?->artifact_planet_id ?? 0)
                ->whereDoesntHave('enemy')
                ->whereDoesntHave('incomingMovements')
                ->limit(1000)
                ->get(['id', 'x', 'y']);
        }

        return $planets
            ->sortBy(fn (Planet $planet) => ($planet->x - $x) ** 2 + ($planet->y - $y) ** 2)
            ->take($count)
            ->values();
    }

    protected function round($value)
    {
        $step = 10 ** max(0, (int) floor(log10($value)) - 1);

        return (int) (round($value / $step) * $step);
    }

    /**
     * Write to the chat of the alliance.
     */
    protected function log(Enemy $enemy, ?User $user, $event)
    {
        $enemy->alliance->messages()->create([
            'user_id' => $user?->id,
            'event' => $event,
            'message' => trans('messages.enemy.title', ['name' => $enemy->name, 'level' => $enemy->level]),
        ]);
    }

    protected function refresh(Enemy $enemy)
    {
        event(new PlanetUpdated($enemy->planet_id));

        $ids = $enemy->isBoss()
            ? User::where('alliance_id', $enemy->alliance_id)->where('is_bot', false)->pluck('id')
            : [$enemy->user_id];

        foreach (array_filter(collect($ids)->all()) as $id) {
            event(new UserUpdated($id));
        }
    }
}
