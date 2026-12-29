<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\DailyTask;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserActivity;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class TaskManager
{
    const BUILD = 'build';

    const TRAIN = 'train';

    const TRANSMUTE = 'transmute';

    const TRADE = 'trade';

    const SCOUT = 'scout';

    const ATTACK = 'attack';

    const MISSION = 'mission';

    const EXPEDITION = 'expedition';

    const PIRATE = 'pirate';

    const BOSS = 'boss';

    const MARKET = 'market';

    const LOGIN = 'login';

    /**
     * The bosses of the story.
     */
    const CAMPAIGN = 'campaign';

    /**
     * The number of the daily tasks.
     */
    const DAILY_COUNT = 3;

    /**
     * The days until the login bonus starts again.
     */
    const LOGIN_DAYS = 7;

    /**
     * The steps of the introduction with the energy, experience, solarion,
     * and the place where the player can do it.
     */
    const TUTORIAL = [
        'miner' => [300, 50, 0, 'home'],
        'producer' => [300, 50, 0, 'home'],
        'transmute' => [400, 75, 0, 'home'],
        'upgrade' => [500, 100, 0, 'home'],
        'container' => [600, 125, 0, 'home'],
        'trader' => [750, 150, 0, 'home'],
        'trainer' => [1000, 200, 0, 'home'],
        'train' => [1000, 200, 0, 'home'],
        'scout' => [1200, 250, 0, 'starmap'],
        'tour' => [1200, 250, 0, 'home'],
        'mission' => [1500, 300, 1, 'mothership'],
        'planet' => [3000, 500, 1, 'starmap'],
        'alliance' => [2000, 400, 1, 'alliance'],
    ];

    /**
     * Nobody can finish these steps in a few minutes. All steps before them are
     * guided, the player does them directly one after the other.
     */
    const LONG_STEPS = ['mission', 'planet', 'alliance'];

    /**
     * The buildings which belong to the steps.
     */
    const STEP_BUILDINGS = [
        'miner' => Building::TYPE_MINER,
        'producer' => Building::TYPE_PRODUCER,
        'transmute' => Building::TYPE_PRODUCER,
        'container' => Building::TYPE_CONTAINER,
        'trader' => Building::TYPE_TRADER,
        'trainer' => Building::TYPE_TRAINER,
        'train' => Building::TYPE_TRAINER,
    ];

    const TOUR = 'tour';

    /**
     * Nobody has to wait during the guided steps.
     */
    const GUIDED_SECONDS = 10;

    const START_RESOURCES = 100;

    /**
     * Count an activity of the player.
     */
    public function track(User $user, $type, $amount = 1)
    {
        if ($user->is_bot || ! $user->isStarted() || $amount < 1) {
            return;
        }

        UserActivity::upsert(
            [['user_id' => $user->id, 'type' => $type, 'count' => $amount]],
            ['user_id', 'type'],
            ['count' => DB::raw(Universe::sql('user_activities.count + ').(int) $amount)]
        );

        if (config('game.task.is_enabled')) {
            $this->daily($user);

            DailyTask::where('user_id', $user->id)
                ->where('day', $this->today())
                ->where('type', $type)
                ->whereNull('claimed_at')
                ->increment('count', (int) $amount);
        }

        event(new UserUpdated($user->id));
    }

    /**
     * Get the titles of the introduction.
     *
     * @return array
     */
    public function tutorialTitles()
    {
        $names = $this->names();

        return array_map(
            fn ($key) => trans("messages.task.tutorial.{$key}.title", $names), array_keys(static::TUTORIAL)
        );
    }

    /**
     * Get the steps of the introduction.
     *
     * @return array
     */
    public function tutorial(User $user)
    {
        $progress = $this->tutorialProgress($user);
        $names = $this->names();
        $steps = [];

        foreach (array_keys(static::TUTORIAL) as $i => $key) {
            [$energy, $experience, $solarion, $place] = static::TUTORIAL[$key];
            [$count, $target] = $progress[$key];
            $isClaimed = $i < $user->tutorial_step;

            $steps[] = [
                'key' => $key,
                'title' => trans("messages.task.tutorial.{$key}.title", $names),
                'description' => trans("messages.task.tutorial.{$key}.description", $names),
                'place' => $place,
                'is_long' => in_array($key, static::LONG_STEPS),
                'why' => trans("messages.task.tutorial.{$key}.why", $names),
                'voice' => $this->tutorialVoice($key, $names),
                'count' => $isClaimed ? $target : min($count, $target),
                'target' => $target,
                'is_claimed' => $isClaimed,
                'is_claimable' => $i == $user->tutorial_step && $count >= $target,
                'reward' => $this->reward($energy, $experience, $solarion),
            ] + ($i == $user->tutorial_step ? $this->guide($user, $key) : []);
        }

        return $steps;
    }

    /**
     * Get the sentences which are read aloud.
     *
     * @return string
     */
    public function tutorialVoice($key, ?array $names = null)
    {
        $names ??= $this->names();

        return str_replace(['„', '“', '”'], '', trans("messages.task.tutorial.{$key}.why", $names)
            .' '.trans("messages.task.tutorial.{$key}.description", $names));
    }

    /**
     * Get the seconds until something is finished. What the player needs for the
     * current step of the introduction is finished at once.
     *
     * @return int
     */
    public function guidedTime(User $user, $seconds, $steps)
    {
        $isGuided = ! $user->is_bot && ! $user->is_tutorial_hidden && config('game.task.is_tutorial_enabled')
            && in_array(array_keys(static::TUTORIAL)[$user->tutorial_step] ?? null, (array) $steps, true);

        return $isGuided ? min($seconds, static::GUIDED_SECONDS) : $seconds;
    }

    /**
     * Is the player still guided through the first steps?
     *
     * @return bool
     */
    public function isGuided(User $user)
    {
        $step = array_keys(static::TUTORIAL)[$user->tutorial_step] ?? null;

        return $step && ! $user->is_tutorial_hidden && config('game.task.is_tutorial_enabled')
            && ! in_array($step, static::LONG_STEPS, true);
    }

    /**
     * Get the steps which need a new building of this type.
     *
     * @return array
     */
    public static function constructionSteps($type)
    {
        return array_diff(array_keys(static::STEP_BUILDINGS, $type), [static::TRANSMUTE, static::TRAIN]);
    }

    /**
     * Get what the browser needs to show the way.
     *
     * @return array
     */
    protected function guide(User $user, $key)
    {
        $buildings = isset(static::STEP_BUILDINGS[$key])
            ? Building::where('type', static::STEP_BUILDINGS[$key])->orderBy('id')->pluck('id')
            : collect();

        // Only the missing storage is interesting.
        if ($key === 'container') {
            $buildings = $buildings->diff($this->grids($user)->pluck('building_id'))->values();
        }

        $planets = $user->planets();

        return [
            'building_ids' => $buildings,
            'unit_id' => $key === static::TRAIN ? Unit::findByType(Unit::TYPE_SCOUT)?->id : null,
            'is_running' => match ($key) {
                'miner', 'producer', 'container', 'trader', 'trainer' => $planets->whereHas(
                    'constructions', fn ($query) => $query->whereIn('constructions.building_id', $buildings)
                )->exists(),
                'upgrade' => $planets->whereHas('upgrades')->exists(),
                static::TRAIN => $planets->whereHas('trainings')->exists(),
                static::SCOUT => $user->movements()->where('type', Movement::TYPE_SCOUT)->exists(),
                default => false,
            },
        ];
    }

    /**
     * Get the daily tasks and create them if it is a new day.
     *
     * @return \Illuminate\Database\Eloquent\Collection|DailyTask[]
     */
    public function daily(User $user)
    {
        $query = fn () => DailyTask::where('user_id', $user->id)
            ->where('day', $this->today())
            ->orderBy('id')
            ->get();

        $tasks = $query();

        if ($tasks->isNotEmpty() || ! $user->isStarted()) {
            return $tasks;
        }

        return DB::transaction(function () use ($user, $query) {
            User::whereKey($user->id)->lockForUpdate()->first();

            $tasks = $query();

            if ($tasks->isEmpty()) {
                DailyTask::where('user_id', $user->id)
                    ->where('day', '<', $this->now()->subWeek()->toDateString())
                    ->delete();

                foreach ($this->createDaily($user) as $type => $target) {
                    DailyTask::create([
                        'user_id' => $user->id,
                        'day' => $this->today(),
                        'type' => $type,
                        'target' => $target,
                        'energy' => 400 + 200 * $user->level,
                        'experience' => 80 + 40 * $user->level,
                    ]);
                }

                $tasks = $query();
            }

            return $tasks;
        });
    }

    /**
     * Get the login bonus.
     *
     * @return array
     */
    public function login(User $user)
    {
        $isClaimed = $user->login_bonus_on === $this->today();
        $streak = $isClaimed || $user->login_bonus_on === $this->now()->subDay()->toDateString()
            ? $user->login_streak
            : 0;

        // The day which is or was claimed today.
        $current = $isClaimed ? $streak : $streak + 1;
        $day = ($current - 1) % static::LOGIN_DAYS + 1;

        $days = [];

        for ($i = 1; $i <= static::LOGIN_DAYS; ++$i) {
            $days[] = [
                'day' => $i,
                'is_claimed' => $i < $day || ($i == $day && $isClaimed),
                'is_claimable' => $i == $day && ! $isClaimed,
                'reward' => $this->reward(
                    (150 + 50 * $user->level) * $i, 20 * $i, $i == static::LOGIN_DAYS ? 1 : 0
                ),
            ];
        }

        return [
            'streak' => $streak,
            'is_claimable' => ! $isClaimed,
            'days' => $days,
        ];
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $tutorial = config('game.task.is_tutorial_enabled') ? $this->tutorial($user) : [];
        $login = config('game.task.is_enabled') ? $this->login($user) : null;
        $daily = config('game.task.is_enabled') ? $this->daily($user) : collect();

        $daily = $daily->map(fn (DailyTask $task) => [
            'id' => $task->id,
            'type' => $task->type,
            'title' => trans("messages.task.daily.{$task->type}", [
                'count' => number_format($task->target, 0, ',', app()->getLocale() === 'de' ? '.' : ','),
            ]),
            'count' => min($task->count, $task->target),
            'target' => $task->target,
            'is_claimed' => $task->claimed_at !== null,
            'is_claimable' => ! $task->claimed_at && $task->count >= $task->target,
            'reward' => $this->reward($task->energy, $task->experience),
        ])->values()->toArray();

        return [
            'tutorial' => $tutorial,
            'is_tutorial_hidden' => (bool) $user->is_tutorial_hidden,
            'login' => $login,
            'daily' => $daily,
            'daily_bonus' => $this->reward(0, 0, 1),
            'reset_at' => $this->now()->addDay()->startOfDay()->utc()->toDateTimeString(),
            'claimable_count' => collect($tutorial)->where('is_claimable', true)->count()
                + collect($daily)->where('is_claimable', true)->count()
                + ($login && $login['is_claimable'] ? 1 : 0),
        ];
    }

    /**
     * Claim the reward of the current introduction step.
     */
    public function claimTutorial(User $user)
    {
        $this->claim($user, 'is_tutorial_enabled', function (User $user) {
            $step = collect($this->tutorial($user))->firstWhere('is_claimable', true);

            if (! $step) {
                throw new BadRequestHttpException();
            }

            // The new mine needs time, but the next step already uses its resources.
            if ($step['key'] === 'producer' && $planet = $user->capital) {
                $planet->stocks()->firstOrNew(['resource_id' => $planet->resource_id])
                    ->setRelation('planet', $planet)
                    ->incrementQuantity(static::START_RESOURCES);
            }

            return ['tutorial_step' => $user->tutorial_step + 1] + ['reward' => $step['reward']];
        });
    }

    /**
     * Claim the login bonus.
     */
    public function claimLogin(User $user)
    {
        $this->claim($user, 'is_enabled', function (User $user) {
            $login = $this->login($user);
            $day = collect($login['days'])->firstWhere('is_claimable', true);

            if (! $day) {
                throw new BadRequestHttpException();
            }

            return [
                'login_streak' => $login['streak'] + 1,
                'login_bonus_on' => $this->today(),
                'reward' => $day['reward'],
            ];
        });

        $this->track($user, static::LOGIN);
    }

    /**
     * Claim the reward of a daily task.
     */
    public function claimDaily(User $user, $taskId)
    {
        $this->claim($user, 'is_enabled', function (User $user) use ($taskId) {
            $tasks = $this->daily($user);
            $task = $tasks->firstWhere('id', $taskId);

            if (! $task || $task->claimed_at || $task->count < $task->target) {
                throw new BadRequestHttpException();
            }

            $task->update(['claimed_at' => Carbon::now()]);

            // There is a bonus for the last one.
            return ['reward' => $this->reward(
                $task->energy, $task->experience, $tasks->every(fn ($task) => $task->claimed_at) ? 1 : 0
            )];
        });
    }

    /**
     * Give the reward to the player.
     */
    public function claim(User $user, $setting, callable $callback)
    {
        if (! config("game.task.{$setting}")) {
            throw new BadRequestHttpException();
        }

        DB::transaction(function () use ($user, $callback) {
            // The lock prevents that a reward is claimed twice.
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $values = $callback($user);
            $reward = $values['reward'];
            unset($values['reward']);

            $user->update($values + [
                'energy' => $user->energy + $reward['energy'],
                'last_energy_changed' => Carbon::now(),
                'experience' => $user->experience + $reward['experience'],
                'solarion' => $user->solarion + $reward['solarion'],
            ]);
        });
    }

    /**
     * Get the reward.
     *
     * @return array
     */
    public function reward($energy, $experience, $solarion = 0)
    {
        $factor = config('game.task.reward_factor');

        return [
            'energy' => (int) round($energy * $factor),
            'experience' => (int) round($experience * $factor),
            'solarion' => $solarion,
        ];
    }

    /**
     * Get the count and the target of all introduction steps.
     *
     * @return array
     */
    protected function tutorialProgress(User $user)
    {
        $grids = $this->grids($user);
        $activities = UserActivity::where('user_id', $user->id)->pluck('count', 'type');
        $built = fn ($type) => $grids->where('type', $type)->count();

        // The players who played before also get the reward.
        $units = (int) max(
            $activities->get(static::TRAIN, 0),
            Population::whereIn('planet_id', $user->planets()->select('id'))->sum('quantity')
        );

        return [
            'miner' => [$built(Building::TYPE_MINER), 1],
            'producer' => [$built(Building::TYPE_PRODUCER), 1],
            'transmute' => [(int) $activities->get(static::TRANSMUTE, 0) > 0 ? 1 : 0, 1],
            'upgrade' => [$grids->max('level') ?? 0, 2],
            'container' => [$grids->where('type', Building::TYPE_CONTAINER)->unique('building_id')->count(), 2],
            'trader' => [$built(Building::TYPE_TRADER), 1],
            'trainer' => [$built(Building::TYPE_TRAINER), 1],
            'train' => [$units, 5],
            'scout' => [$user->attackBattleLogs()->where('type', BattleLog::TYPE_SCOUT)->count(), 1],
            'tour' => [(int) $activities->get(static::TOUR, 0) > 0 ? 1 : 0, 1],
            'mission' => [$user->missionLogs()->count(), 1],
            'planet' => [$user->planets()->count(), 2],
            'alliance' => [$user->alliance_id ? 1 : 0, 1],
        ];
    }

    /**
     * Get the types and the levels of the buildings.
     *
     * @return \Illuminate\Support\Collection
     */
    protected function grids(User $user)
    {
        return Grid::toBase()
            ->join('planets', 'planets.id', '=', 'grids.planet_id')
            ->join('buildings', 'buildings.id', '=', 'grids.building_id')
            ->where('planets.user_id', $user->id)
            ->get(['grids.building_id', 'grids.level', 'buildings.type', 'buildings.end_level']);
    }

    /**
     * Get the names of the buildings and units for the texts.
     *
     * @return array
     */
    protected function names()
    {
        $buildings = Building::orderBy('id')->get();
        $name = fn ($type) => $buildings->firstWhere('type', $type)?->translation('name') ?? '';

        return [
            'miner' => $name(Building::TYPE_MINER),
            'producer' => $name(Building::TYPE_PRODUCER),
            'trader' => $name(Building::TYPE_TRADER),
            'trainer' => $name(Building::TYPE_TRAINER),
            'containers' => $buildings->where('type', Building::TYPE_CONTAINER)
                ->map(fn (Building $building) => $building->translation('name'))
                ->implode(trans('messages.task.and')),
            'scout' => Unit::findByType(Unit::TYPE_SCOUT)?->translation('name') ?? '',
            'settler' => Unit::findByType(Unit::TYPE_SETTLER)?->translation('name') ?? '',
        ];
    }

    /**
     * Choose the tasks which the player can really do.
     *
     * @return array
     */
    protected function createDaily(User $user)
    {
        $grids = $this->grids($user);
        $types = $grids->pluck('type')->unique();
        $planets = $user->planets()->get(['id', 'capacity', 'mining_rate']);

        // The player needs a few hours of mining for it, and it fits into the storage.
        $resources = (int) max(50, round(min(
            $planets->sum('capacity') * 0.1, $planets->sum('mining_rate') * 6
        )));

        $targets = [
            static::BUILD => 2,
            static::TRANSMUTE => $resources,
            static::TRADE => $resources,
            static::TRAIN => 5 + $user->level,
            static::SCOUT => 2,
            static::ATTACK => 1,
            static::MISSION => 1,
            static::EXPEDITION => 1,
        ];

        $hasTrader = $types->contains(Building::TYPE_TRADER);
        $hasTrainer = $types->contains(Building::TYPE_TRAINER);

        $possible = array_keys(array_filter([
            static::BUILD => $grids->contains(fn ($grid) => $grid->level < $grid->end_level)
                || Grid::whereNull('building_id')->whereIn('planet_id', $planets->modelKeys())->exists(),
            static::TRANSMUTE => $types->contains(Building::TYPE_PRODUCER),
            static::TRADE => $hasTrader,
            static::TRAIN => $hasTrainer,
            static::SCOUT => $hasTrainer,
            static::ATTACK => $hasTrainer,
            static::MISSION => $hasTrader && $user->findNotExpiredMissions()->isNotEmpty(),
            static::EXPEDITION => $hasTrader && $hasTrainer && $user->findNotExpiredExpeditions()->isNotEmpty(),
        ]));

        shuffle($possible);

        // A new player gets the tasks which are possible soon.
        $types = array_slice(array_unique(array_merge(
            $possible, [static::BUILD, static::TRANSMUTE, static::TRADE]
        )), 0, static::DAILY_COUNT);

        return array_intersect_key($targets, array_flip($types));
    }

    /**
     * Get the time in the timezone of the game.
     *
     * @return Carbon
     */
    protected function now()
    {
        return Carbon::now(config('game.admin_timezone'));
    }

    /**
     * Get the current day.
     *
     * @return string
     */
    protected function today()
    {
        return $this->now()->toDateString();
    }
}
