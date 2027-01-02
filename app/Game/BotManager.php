<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates the bots and lets them play. A bot is a normal player: it pays the
 * same prices and waits as long as everybody else.
 */
class BotManager
{
    const SKILL_BEGINNER = 1;
    const SKILL_ADVANCED = 2;
    const SKILL_EXPERT = 3;

    const BEHAVIOR_PEACEFUL = 1;
    const BEHAVIOR_BALANCED = 2;
    const BEHAVIOR_AGGRESSIVE = 3;

    const LOCK_SECONDS = 120;

    const NAMES = [
        'Nova', 'Orion', 'Vega', 'Atlas', 'Lyra', 'Kepler', 'Rigel', 'Astra', 'Titan', 'Juno', 'Sirius', 'Draco',
        'Luna', 'Cosmo', 'Mira', 'Altair', 'Nemo', 'Zara', 'Raven', 'Falk', 'Echo', 'Kira', 'Dax', 'Selene',
        'Pixel', 'Comet', 'Quasar', 'Nebula', 'Vektor', 'Onyx', 'Tarek', 'Milo', 'Freya', 'Loki', 'Ares', 'Nyx',
    ];

    const SURNAMES = [
        'Voss', 'Stern', 'Kane', 'Falke', 'Prime', 'Wolf', 'Drake', 'Storm', 'Frost', 'Hunter', 'Pilot', 'Star',
        'Fuchs', 'Berg', 'Flint', 'Reed', 'Zero', 'Blitz', 'Kern', 'Moon', 'Steel', 'Ray', 'Sky', 'Bolt',
    ];

    /**
     * Constructor.
     */
    public function __construct(
        protected Auth $auth,
        protected Cache $cache,
        protected DatabaseManager $database,
        protected ExceptionHandler $exceptionHandler,
        protected StartManager $startManager,
        protected StateManager $stateManager
    ) {
    }

    /**
     * Create a bot with an own planet.
     *
     * @param int $level The level of the first buildings, zero is a usual start
     *
     * @return User|null
     */
    public function create($skill, $behavior, $level = 0)
    {
        return $this->database->transaction(function () use ($skill, $behavior, $level) {
            $capital = Planet::findFreeCapital();

            if (! $capital) {
                return null;
            }

            $bot = new User([
                'username' => $this->findName(),
                'email' => 'bot-'.Str::lower(Str::random(16)).'@bot.invalid',
                // Nobody knows the password, so nobody can log in.
                'password' => bcrypt(Str::random(40)),
                'energy' => config('game.user.start_energy') * max(1, $level) ** 2,
                'solarion' => config('game.user.start_solarion'),
                'is_notification_enabled' => false,
                'last_energy_changed' => Carbon::now(),
            ]);

            $bot->forceFill([
                'email_verified_at' => Carbon::now(),
                'is_bot' => true,
                'bot_skill' => $skill,
                'bot_behavior' => $behavior,
                'bot_next_at' => Carbon::now()->addSeconds(mt_rand(0, config('game.bot.interval'))),
            ]);

            // The numbers of the players are the same as in the main game.
            if (Universe::isSeason()) {
                $bot->id = max(Universe::FIRST_BOT_ID, User::max('id') + 1);
            }

            $bot->save();

            $this->startManager->start($bot, $capital, false);

            if ($level) {
                $this->develop($bot->fresh(), $level);
            }

            return $bot->fresh();
        });
    }

    /**
     * Let the bots play whose turn it is.
     *
     * @param int  $limit
     * @param int  $seconds
     * @param bool $isForced Do not wait for the next turn
     *
     * @return int
     */
    public function run($limit = 20, $seconds = 20, $isForced = false)
    {
        if (! config('game.bot.is_enabled')) {
            return 0;
        }

        $ids = User::where('is_bot', true)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->when(! $isForced, fn ($query) => $query->where('bot_next_at', '<=', Carbon::now()))
            ->orderBy('bot_next_at')
            ->limit($limit)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        $lock = $this->cache->lock('bot-manager', static::LOCK_SECONDS);

        if (! $lock->get()) {
            return 0;
        }

        $end = microtime(true) + $seconds;
        $count = 0;

        try {
            foreach ($ids as $id) {
                if (microtime(true) > $end) {
                    break;
                }

                $this->act($id);

                ++$count;
            }
        } finally {
            $lock->release();
        }

        return $count;
    }

    /**
     * Let the bot play its turn.
     */
    public function act($id)
    {
        $guard = $this->auth->guard();
        $previous = $guard->hasUser() ? $guard->user() : null;

        try {
            $this->database->transaction(function () use ($guard, $id) {
                $bot = User::where('is_bot', true)->lockForUpdate()->find($id);

                if (! $bot || ! $bot->capital) {
                    return;
                }

                // The managers of the game work with the current user.
                $guard->setUser($bot);

                app(BotTurn::class)->play($bot);
            });
        } catch (Throwable $e) {
            $this->exceptionHandler->report($e);
        } finally {
            if ($previous) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }

            User::whereKey($id)->toBase()->update([
                'bot_next_at' => $this->nextTurn(User::whereKey($id)->value('bot_skill')),
            ]);
        }
    }

    /**
     * Choose the building which is the most useful for the grid.
     *
     * @return Building|null
     */
    public function chooseBuilding(Grid $grid, $behavior)
    {
        $weights = [
            Building::TYPE_PRODUCER => 6,
            Building::TYPE_TRADER => 5,
            Building::TYPE_CONTAINER => 3,
            Building::TYPE_TRAINER => $behavior === static::BEHAVIOR_AGGRESSIVE ? 4 : 2.5,
            Building::TYPE_SCOUT => 1,
            Building::TYPE_SUPPORT => 2,
            Building::TYPE_DEFENSIVE => $behavior === static::BEHAVIOR_PEACEFUL ? 3 : 2,
        ];

        $counts = $grid->planet->grids()->whereNotNull('building_id')->pluck('building_id')
            ->concat($grid->planet->constructions()->pluck('constructions.building_id'))
            ->countBy();

        return $grid->constructionBuildings()
            ->sortBy(fn (Building $building) => ($counts->get($building->id, 0) + 1) / ($weights[$building->type] ?? 1))
            ->first();
    }

    /**
     * Get the time of the next turn.
     *
     * @return Carbon
     */
    protected function nextTurn($skill)
    {
        $factor = [static::SKILL_BEGINNER => 2, static::SKILL_EXPERT => 0.5][$skill] ?? 1;

        return Carbon::now()->addSeconds(
            (int) (config('game.bot.interval') * $factor * mt_rand(70, 130) / 100)
        );
    }

    /**
     * Give the bot the buildings of a player who plays for a while.
     */
    protected function develop(User $bot, $level)
    {
        $planet = $bot->capital->setRelation('user', $bot);
        $experience = 0;

        Grid::withoutEvents(function () use ($bot, $planet, $level, &$experience) {
            $grids = $planet->grids()->orderByDesc('type')->get();

            foreach ($grids as $grid) {
                $grid->setRelation('planet', $planet);

                $building = $grid->building ?: $this->chooseBuilding($grid, $bot->bot_behavior);

                if (! $building) {
                    continue;
                }

                $end = min($level, $building->end_level);

                $grid->update(['building_id' => $building->id, 'level' => $end]);

                for ($i = 1; $i <= $end; ++$i) {
                    $experience += $building->applyModifiers(['level' => $i])->construction_experience;
                }
            }
        });

        $this->stateManager->syncPlanet($planet->fresh());

        $bot->fresh()->incrementExperience($experience);
    }

    /**
     * Find a free name.
     *
     * @return string
     */
    protected function findName()
    {
        do {
            $first = static::NAMES[array_rand(static::NAMES)];
            $last = static::SURNAMES[array_rand(static::SURNAMES)];

            $name = match (mt_rand(1, 5)) {
                1 => "{$first}{$last}",
                2 => "{$first}_{$last}",
                3 => $first.mt_rand(2, 99),
                4 => Str::lower($first.$last),
                5 => $last.mt_rand(10, 999),
            };
        } while (User::where('username', $name)->exists());

        return $name;
    }
}
