<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Pass;
use App\Models\PassScore;
use App\Models\Skin;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The galaxy pass. The daily tasks bring points, and the stages unlock new
 * looks. One row is free, the golden one costs Solarion once. Nothing of it
 * makes anybody stronger. Both galaxies share the same pass.
 */
class PassManager
{
    const FREE = 'free';

    const PREMIUM = 'premium';

    /**
     * The looks of the stages. A pass comes back after all the others.
     */
    const THEMES = [
        'fire' => [
            self::FREE => [
                2 => ['title', 'spark'], 4 => ['frame', 'copper'], 6 => ['drone', 'magma'], 8 => ['planet', 'sparks'],
            ],
            self::PREMIUM => [
                1 => ['title', 'firebird'], 2 => ['frame', 'flame'], 3 => ['drone', 'phoenix'], 4 => ['planet', 'corona'],
                5 => ['card', 'volcano'], 6 => ['title', 'sunlord'], 7 => ['frame', 'solar'], 8 => ['card', 'phoenix'],
            ],
        ],
        'deep' => [
            self::FREE => [
                2 => ['title', 'drifter'], 4 => ['frame', 'steel'], 6 => ['drone', 'mist'], 8 => ['planet', 'pearls'],
            ],
            self::PREMIUM => [
                1 => ['title', 'diver'], 2 => ['frame', 'wave'], 3 => ['drone', 'abyss'], 4 => ['planet', 'tide'],
                5 => ['card', 'reef'], 6 => ['title', 'leviathan'], 7 => ['frame', 'vortex'], 8 => ['card', 'leviathan'],
            ],
        ],
    ];

    const STAGES = 8;

    /**
     * The daily reward and the three daily tasks bring the same.
     */
    const POINTS = 25;

    const DAY_POINTS = 100;

    /**
     * The Solarion for a look which the player has from an earlier pass.
     */
    const DUPLICATE = [self::FREE => 1, self::PREMIUM => 2];

    /**
     * @return Pass|null
     */
    public function current()
    {
        return Universe::inMain(fn () => ! config('game.pass.is_enabled') ? null : Pass::whereNull('finished_at')
            ->where('starts_at', '<=', Carbon::now())
            ->where('ended_at', '>', Carbon::now())
            ->orderBy('id')
            ->first());
    }

    /**
     * Give the points for a daily task or the daily reward.
     */
    public function score(User $user, $points = self::POINTS)
    {
        $pass = $user->is_bot ? null : $this->current();

        if (! $pass) {
            return;
        }

        Universe::inMain(fn () => DB::transaction(function () use ($pass, $user, $points) {
            $score = $this->lock($pass, $user->id);
            $today = Carbon::now(config('game.admin_timezone'))->toDateString();
            $before = $score->day === $today ? $score->day_points : 0;
            $points = min($points, static::DAY_POINTS - $before);

            if ($points > 0) {
                $score->update(['points' => $score->points + $points, 'day' => $today, 'day_points' => $before + $points]);
            }
        }, 3));

        event(new UserUpdated($user->id));
    }

    /**
     * Finish the old pass and start the next one.
     */
    public function run()
    {
        if (Universe::isSeason()) {
            return;
        }

        // Two cronjobs at the same time must not create two passes.
        Cache::lock('passes', 60)->get(function () {
            Pass::whereNull('finished_at')
                ->where('ended_at', '<=', Carbon::now())
                ->orderBy('id')
                ->get()
                ->each(fn (Pass $pass) => $this->finish($pass));

            if (config('game.pass.is_enabled') && ! Pass::whereNull('finished_at')->exists()) {
                $this->start();
            }
        });
    }

    /**
     * Get what the menu needs.
     *
     * @return array|null
     */
    public function summary(User $user)
    {
        $pass = $this->current();

        if (! $pass) {
            return null;
        }

        $score = $this->own($pass, $user);

        return ['name' => $pass->name, 'claimable_count' => $score ? count($this->left($pass, $score)) : 0];
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $pass = $this->current();

        if (! $pass) {
            return ['pass' => null];
        }

        $score = $this->own($pass, $user) ?? new PassScore(['points' => 0, 'free_stage' => 0, 'premium_stage' => 0]);
        $reached = $this->reached($pass, $score);
        $today = Carbon::now(config('game.admin_timezone'))->toDateString();
        $stages = [];

        for ($stage = 1; $stage <= static::STAGES; ++$stage) {
            $rows = [];

            foreach ([static::FREE, static::PREMIUM] as $row) {
                $reward = static::THEMES[$pass->theme][$row][$stage] ?? null;
                $isOpen = $row === static::FREE || $score->is_premium;

                $rows[$row] = $reward ? [
                    'slot' => $reward[0],
                    'type' => $reward[1],
                    'name' => trans("messages.skin.names.{$reward[0]}.{$reward[1]}"),
                    'image' => $reward[0] === SkinManager::CARD ? NewsManager::image("card-{$reward[1]}") : null,
                    'is_claimed' => $stage <= $score->{"{$row}_stage"},
                    'is_claimable' => $isOpen && $stage <= $reached && $stage > $score->{"{$row}_stage"},
                    'is_locked' => ! $isOpen,
                ] : null;
            }

            $stages[] = ['stage' => $stage, 'is_reached' => $stage <= $reached] + $rows;
        }

        return [
            'pass' => [
                'name' => $pass->name,
                'text' => trans("messages.pass.themes.{$pass->theme}.text"),
                'image' => NewsManager::image("pass-{$pass->theme}"),
                'price' => $pass->price,
                'stage_points' => $pass->stage_points,
                'ended_at' => $pass->ended_at->toDateTimeString(),
            ],
            'points' => $score->points,
            'stage' => $reached,
            'day_points' => $score->day === $today ? $score->day_points : 0,
            'max_day_points' => static::DAY_POINTS,
            'is_premium' => (bool) $score->is_premium,
            'claimable_count' => count($this->left($pass, $score)),
            'solarion' => (int) $user->solarion,
            'stages' => $stages,
        ];
    }

    /**
     * Claim everything that is reached.
     */
    public function claim(User $user)
    {
        $pass = $this->current();

        abort_unless($pass, 404);

        Universe::inMain(fn () => DB::transaction(function () use ($pass, $user) {
            $score = $this->lock($pass, $user->id);

            // The pass could have ended in this moment.
            abort_if(Pass::whereKey($pass->id)->value('finished_at') || ! $this->left($pass, $score), 400);

            $this->pay($pass, $score);
        }, 3));

        event(new UserUpdated($user->id));
    }

    /**
     * Buy the golden row, it also opens the stages which are reached already.
     *
     * @param int $price the price which the player has seen
     */
    public function buy(User $user, $price)
    {
        $pass = $this->current();

        abort_unless($pass, 404);
        abort_unless($pass->price === (int) $price, 409);

        Universe::inMain(fn () => DB::transaction(function () use ($pass, $user) {
            $score = $this->lock($pass, $user->id);

            // Two fast taps only pay once.
            if ($score->is_premium) {
                return;
            }

            abort_if(Pass::whereKey($pass->id)->value('finished_at'), 404);

            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $user->hasSolarion($pass->price)) {
                throw new HttpException(402);
            }

            $user->decrementSolarion($pass->price);
            $score->update(['is_premium' => true]);
        }, 3));

        event(new UserUpdated($user->id));
    }

    /**
     * Start a pass which ends on a monday.
     */
    protected function start()
    {
        $themes = array_keys(static::THEMES);
        $end = Carbon::now(config('game.admin_timezone'))
            ->addDays((int) config('game.pass.days'))
            ->startOfWeek(Carbon::MONDAY)
            ->addWeek();

        $pass = Pass::create([
            'theme' => $themes[Pass::count() % count($themes)],
            'price' => max(1, (int) config('game.pass.price')),
            'stage_points' => max(1, (int) config('game.pass.stage_points')),
            'starts_at' => Carbon::now(),
            'ended_at' => $end->utc(),
        ]);

        app(NewsManager::class)->write('pass', "pass-{$pass->theme}", ['name' => ["messages.pass.themes.{$pass->theme}.name"]]);

        $this->refresh();
    }

    /**
     * Nobody loses something that was reached.
     */
    protected function finish(Pass $pass)
    {
        if (! Pass::whereKey($pass->id)->whereNull('finished_at')->update(['finished_at' => Carbon::now()])) {
            return;
        }

        $pass->scores()->where('points', '>=', $pass->stage_points)->pluck('user_id')->each(function ($userId) use ($pass) {
            $names = DB::transaction(function () use ($pass, $userId) {
                $score = $this->lock($pass, $userId);
                $left = $this->left($pass, $score);

                $this->pay($pass, $score);

                return array_map(fn ($reward) => trans("messages.skin.names.{$reward[1]}.{$reward[2]}"), $left);
            }, 3);

            if ($names) {
                $message = Message::create(['recipient_id' => $userId, 'message' => trans('messages.pass.message', [
                    'name' => $pass->name, 'rewards' => implode(', ', $names),
                ])]);

                User::find($userId)->notify(new MessageSended($message->id, false));
                event(new UserUpdated($userId));
            }
        });

        $this->refresh();
    }

    /**
     * The open pages show another pass now.
     */
    protected function refresh()
    {
        User::whereNotNull('started_at')->where('is_bot', false)->toBase()->increment('sync_version');
    }

    /**
     * Give everything that is left.
     */
    protected function pay(Pass $pass, PassScore $score)
    {
        $solarion = 0;

        foreach ($this->left($pass, $score) as [$row, $slot, $type]) {
            $keys = ['user_id' => $score->user_id, 'slot' => $slot, 'type' => $type];

            if (Skin::where($keys)->exists()) {
                $solarion += static::DUPLICATE[$row];
            } else {
                Skin::create($keys + ['solarion' => 0]);
            }
        }

        if ($solarion) {
            User::whereKey($score->user_id)->increment('solarion', $solarion);
        }

        $reached = $this->reached($pass, $score);

        $score->update(['free_stage' => $reached] + ($score->is_premium ? ['premium_stage' => $reached] : []));
    }

    /**
     * Get the rewards which are reached but not claimed.
     *
     * @return array with the row, the slot and the type
     */
    protected function left(Pass $pass, PassScore $score)
    {
        $reached = $this->reached($pass, $score);
        $left = [];

        foreach ($score->is_premium ? [static::FREE, static::PREMIUM] : [static::FREE] as $row) {
            foreach (static::THEMES[$pass->theme][$row] as $stage => $reward) {
                if ($stage <= $reached && $stage > $score->{"{$row}_stage"}) {
                    $left[] = [$row, ...$reward];
                }
            }
        }

        return $left;
    }

    /**
     * @return int
     */
    protected function reached(Pass $pass, PassScore $score)
    {
        return min(static::STAGES, intdiv($score->points, $pass->stage_points));
    }

    /**
     * @return PassScore|null
     */
    protected function own(Pass $pass, User $user)
    {
        return Universe::inMain(fn () => PassScore::where(['pass_id' => $pass->id, 'user_id' => $user->id])->first());
    }

    /**
     * The lock prevents that a reward is claimed twice.
     *
     * @return PassScore
     */
    protected function lock(Pass $pass, $userId)
    {
        $keys = ['pass_id' => $pass->id, 'user_id' => $userId];

        PassScore::insertOrIgnore($keys + ['created_at' => Carbon::now()]);

        return PassScore::where($keys)->lockForUpdate()->first();
    }
}
