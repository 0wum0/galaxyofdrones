<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\Enemy;
use App\Models\Invasion;
use App\Models\InvasionScore;
use App\Models\Message;
use App\Models\Planet;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Bounds;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The swarm. All alliances fight against it and each other for the first place.
 */
class InvasionManager
{
    /**
     * A living nest weakens the mines of the planets in this distance.
     */
    const RADIUS = 2000;

    /**
     * The solarion for each member of the best alliances after a victory.
     */
    const SOLARION = [3, 2, 1];

    /**
     * More nests would be too much for the starmap.
     */
    const MAX_NESTS = 40;

    /**
     * The positions of the living nests, null if they are not loaded.
     *
     * @var Collection|null
     */
    protected $nests;

    public function __construct(protected EnemyManager $enemyManager)
    {
    }

    /**
     * Load the nests again.
     */
    public function forget()
    {
        $this->nests = null;
    }

    /**
     * Get the running invasion.
     *
     * @return Invasion|null
     */
    public function current()
    {
        return Invasion::where('state', Invasion::STATE_RUNNING)->orderByDesc('id')->first();
    }

    /**
     * Start and finish the invasions.
     */
    public function run()
    {
        // Two cronjobs at the same time must not create two invasions.
        Cache::lock('invasions', 60)->get(function () {
            $invasion = $this->current();

            if ($invasion && ($invasion->defeated_count >= $invasion->nest_count || $invasion->ended_at <= Carbon::now())) {
                $this->finish($invasion);
            } elseif (! $invasion && config('game.invasion.is_enabled') && $this->isDue()) {
                $this->start();
            }

            $this->sync();
        });
    }

    /**
     * Start an invasion.
     *
     * @return Invasion|null
     */
    public function start()
    {
        if ($this->current()) {
            return null;
        }

        $players = $this->enemyManager->activeUsers()->with('capital')->get()->filter->capital->shuffle();

        if ($players->isEmpty()) {
            return null;
        }

        $invasion = Invasion::create(['ended_at' => Carbon::now()->addSeconds(config('game.invasion.duration'))]);

        // Everybody gets a nest before somebody gets the second.
        $count = 0;

        for ($round = 0; $round < config('game.invasion.nest_count'); $round++) {
            foreach ($players as $player) {
                if ($count < static::MAX_NESTS && $this->enemyManager->spawnNest($invasion, $player)) {
                    $count++;
                }
            }
        }

        if (! $count) {
            $invasion->delete();

            return null;
        }

        $invasion->update(['nest_count' => $count]);

        app(NewsManager::class)->invasion($invasion);

        $this->tell($players, trans('messages.invasion.message_start', [
            'count' => $count,
            'time' => $invasion->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
        ]));

        return $invasion;
    }

    /**
     * Remember the damage for the ranking.
     */
    public function score(Enemy $enemy, User $user, $damage)
    {
        $score = InvasionScore::firstOrNew(['invasion_id' => $enemy->invasion_id, 'user_id' => $user->id]);
        $score->damage = (int) $score->damage + $damage;
        $score->alliance_id = $user->alliance_id;
        $score->save();
    }

    /**
     * Weaken the mines near a nest.
     *
     * @return array
     */
    public function apply(Planet $planet, array $attributes)
    {
        if (! empty($attributes['mining_rate']) && $this->isInfested($planet->x, $planet->y)) {
            $attributes['mining_rate'] = (int) round(
                $attributes['mining_rate'] * (1 - min(100, config('game.invasion.mining_penalty')) / 100)
            );
        }

        return $attributes;
    }

    /**
     * Is there a living nest near the position?
     *
     * @return bool
     */
    public function isInfested($x, $y)
    {
        $this->nests ??= $this->positions();

        return $this->nests->contains(fn ($nest) => ($nest[0] - $x) ** 2 + ($nest[1] - $y) ** 2 <= static::RADIUS ** 2);
    }

    /**
     * Get everything for the page.
     *
     * @return array
     */
    public function state(User $user)
    {
        $invasion = $this->current();
        $last = $invasion ?? Invasion::orderByDesc('id')->first();
        $scores = $last ? $last->scores()->with('alliance')->get() : collect();

        return [
            'is_enabled' => (bool) config('game.invasion.is_enabled'),
            'is_running' => (bool) $invasion?->isRunning(),
            'is_won' => $last?->state === Invasion::STATE_WON,
            'has_result' => (bool) $last,
            'ended_at' => $invasion?->ended_at->toDateTimeString(),
            'next_at' => $invasion || ! $last ? null : $this->nextAt($last)->max(Carbon::now())->toDateTimeString(),
            'nest_count' => (int) $last?->nest_count,
            'defeated_count' => (int) $last?->defeated_count,
            'penalty' => (int) config('game.invasion.mining_penalty'),
            'damage' => (int) $scores->firstWhere('user_id', $user->id)?->damage,
            'alliances' => $this->ranking($scores)->take(10)->map(fn ($item) => [
                'tag' => $item['alliance']->tag,
                'name' => $item['alliance']->name,
                'damage' => $item['damage'],
                'is_own' => $item['alliance']->id == $user->alliance_id,
            ]),
            'nests' => $invasion ? $invasion->nests()->with('planet')->get()
                ->map(fn (Enemy $enemy) => $this->enemyManager->transform($enemy, $user))
                ->sortBy('planet.travel_time')
                ->values() : [],
        ];
    }

    /**
     * Get the running invasion for the events of the galaxy.
     *
     * @return array|null
     */
    public function event()
    {
        $invasion = $this->current();

        return $invasion?->isRunning() ? [
            'id' => "invasion-{$invasion->id}",
            'name' => trans('messages.invasion.title'),
            'description' => trans('messages.invasion.description'),
            'icon' => 'fa-bug',
            'image' => NewsManager::image('swarm-nest'),
            'is_running' => true,
            'starts_at' => $invasion->created_at->toDateTimeString(),
            'ended_at' => $invasion->ended_at->toDateTimeString(),
        ] : null;
    }

    /**
     * Sort the alliances by their damage.
     *
     * @return Collection
     */
    protected function ranking(Collection $scores)
    {
        return $scores
            ->filter(fn (InvasionScore $score) => $score->alliance && $score->damage > 0)
            ->groupBy('alliance_id')
            ->map(fn ($items) => ['alliance' => $items->first()->alliance, 'damage' => (int) $items->sum('damage')])
            ->sortBy([['damage', 'desc'], fn ($a, $b) => $a['alliance']->id <=> $b['alliance']->id])
            ->values();
    }

    /**
     * Finish the invasion and share the rewards.
     */
    protected function finish(Invasion $invasion)
    {
        DB::transaction(function () use ($invasion) {
            $invasion = Invasion::whereKey($invasion->id)->lockForUpdate()->first();

            if (! $invasion || $invasion->state !== Invasion::STATE_RUNNING) {
                return;
            }

            $isWon = $invasion->defeated_count >= $invasion->nest_count;

            $invasion->update(['state' => $isWon ? Invasion::STATE_WON : Invasion::STATE_LOST, 'ended_at' => Carbon::now()]);
            $invasion->nests()->get()->each->delete();

            $scores = $invasion->scores()->with('alliance')->orderBy('user_id')->get();
            $ranking = $this->ranking($scores);
            $places = $ranking->map(fn ($item) => $item['alliance']->id)->flip();

            foreach ($scores as $score) {
                $this->reward($score, $isWon, $places->get($score->alliance_id));
            }

            app(NewsManager::class)->invasionEnd($invasion, $isWon, $ranking->first()['alliance'] ?? null);

            foreach ($ranking->take(3) as $index => $item) {
                $this->log($item['alliance'], $isWon, $index + 1);
            }
        });
    }

    protected function reward(InvasionScore $score, $isWon, $place)
    {
        $user = User::whereKey($score->user_id)->lockForUpdate()->first();
        $energy = $isWon ? (int) round($score->damage * config('game.invasion.reward_factor')) : 0;
        $solarion = $isWon && $place !== null ? static::SOLARION[$place] ?? 0 : 0;

        if (! $user) {
            return;
        }

        if ($energy || $solarion) {
            $user->update([
                'energy' => $user->energy + $energy,
                'last_energy_changed' => Carbon::now(),
                'solarion' => $user->solarion + $solarion,
            ]);

            event(new UserUpdated($user->id));
        }

        // The best helpers find the blueprints more often. Who has all gets Solarion.
        $chance = config('game.invasion.blueprint_chance') * ($place === 0 ? 2 : 1);
        $blueprint = null;

        if ($isWon && ! $user->is_bot && mt_rand(1, 100) <= $chance) {
            $blueprint = app(DesignManager::class)->giveBlueprint($user);

            if (! $blueprint) {
                $user->incrementSolarionAndExperience(1, 0);
                $solarion++;
            }
        }

        $number = fn ($value) => number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');

        $lines = [
            trans($isWon ? 'messages.invasion.message_won' : 'messages.invasion.message_lost'),
            trans('messages.invasion.message_damage', ['damage' => $number($score->damage)]),
            $place === null ? null : trans('messages.invasion.message_place', ['alliance' => $score->alliance->name, 'place' => $place + 1]),
            $energy ? trans('messages.invasion.message_reward', ['energy' => $number($energy), 'solarion' => $solarion]) : null,
            $blueprint ? trans('messages.invasion.message_blueprint', ['name' => $blueprint]) : null,
        ];

        $this->tell([$user], implode("\n", array_filter($lines)));
    }

    /**
     * Calculate the mines again after nests have come or gone.
     */
    protected function sync()
    {
        $this->forget();

        $penalty = (int) config('game.invasion.mining_penalty');
        $nests = $this->positions()->map(fn ($nest) => [...$nest, $penalty])->all();
        $before = Cache::get('invasion-nests', []);

        $changed = collect($nests)->concat($before)
            ->reject(fn ($nest) => in_array($nest, $nests) && in_array($nest, $before));

        if ($changed->isEmpty()) {
            return;
        }

        $ids = $changed->flatMap(fn ($nest) => Planet::inBounds(new Bounds(
            $nest[0] - static::RADIUS, $nest[1] - static::RADIUS, $nest[0] + static::RADIUS, $nest[1] + static::RADIUS
        ))->whereNotNull('user_id')->pluck('id'))->unique();

        foreach (Planet::whereKey($ids->all())->with('user')->orderBy('id')->get() as $planet) {
            app(StateManager::class)->syncPlanet($planet);
        }

        Cache::forever('invasion-nests', $nests);
    }

    /**
     * @return Collection
     */
    protected function positions()
    {
        return Enemy::where('type', Enemy::TYPE_SWARM)
            ->where('expires_at', '>', Carbon::now())
            ->with('planet')
            ->orderBy('id')
            ->get()
            ->map(fn (Enemy $enemy) => [(int) $enemy->planet->x, (int) $enemy->planet->y])
            ->toBase();
    }

    protected function isDue()
    {
        $last = Invasion::orderByDesc('id')->first();

        return ! $last || $this->nextAt($last) <= Carbon::now();
    }

    protected function nextAt(Invasion $last)
    {
        return $last->ended_at->copy()->addSeconds(config('game.invasion.interval'));
    }

    protected function log(Alliance $alliance, $isWon, $place)
    {
        $alliance->messages()->create([
            'event' => $isWon ? 'invasion_won' : 'invasion_lost',
            'message' => (string) $place,
        ]);
    }

    /**
     * Write a message to the players.
     */
    protected function tell($users, $text)
    {
        foreach ($users as $user) {
            if (! $user->is_bot) {
                $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

                $user->notify(new MessageSended($message->id, false));
            }
        }
    }
}
