<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Enemy;
use App\Models\Message;
use App\Models\Titan;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The evening event. A titan attacks at a fixed time, and all players fight
 * together against it. Everybody has a rift near the own capital.
 */
class TitanManager
{
    /**
     * The strength for each active player, multiplied with the level ^ 1.5.
     */
    const STRENGTH = 400;

    /**
     * The players who count for the strength have been here in these days.
     */
    const ACTIVE_DAYS = 7;

    /**
     * Each level makes the titan stronger.
     */
    const LEVEL_FACTOR = 0.2;

    /**
     * The damage which is needed for solarion, multiplied with the level.
     */
    const MIN_DAMAGE = 50;

    const SOLARION_WON = 3;

    const SOLARION_LOST = 1;

    /**
     * The extra solarion for the first places after a victory.
     */
    const SOLARION_PLACES = [3, 2, 1];

    /**
     * The countdown is shown in the last hours.
     */
    const NOTE_HOURS = 24;

    const REMINDER_MINUTES = 30;

    const RANKING_COUNT = 10;

    public function __construct(protected EnemyManager $enemyManager)
    {
    }

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.titan.is_enabled') && ! Universe::isSeason();
    }

    /**
     * Get the running titan.
     *
     * @return Titan|null
     */
    public function current()
    {
        return Universe::isSeason() ? null : Titan::where('state', Titan::STATE_RUNNING)->orderByDesc('id')->first();
    }

    /**
     * Remind, start and finish.
     */
    public function run()
    {
        if (Universe::isSeason()) {
            return;
        }

        // Two cronjobs at the same time must not create two titans.
        Cache::lock('titans', 120)->get(function () {
            $titan = $this->current();

            if ($titan) {
                if (! $titan->isRunning()) {
                    $this->finish($titan);
                }

                return;
            }

            if (! static::isEnabled()) {
                return;
            }

            $slot = $this->slot();

            if ($slot <= Carbon::now()) {
                if (! Titan::where('created_at', '>=', $slot)->exists()) {
                    $this->start($slot->copy()->addMinutes($this->duration()));
                }
            } elseif ($slot <= Carbon::now()->addMinutes(static::REMINDER_MINUTES)
                && Cache::add("titan-reminder-{$slot->timestamp}", 1, 86400)) {
                $this->push('soon', ['time' => $this->time($slot)]);
            }
        });
    }

    /**
     * Get the start of the evening which is running or comes next.
     *
     * @return Carbon
     */
    public function slot()
    {
        $slot = Carbon::now(config('game.admin_timezone'))
            ->startOfWeek(Carbon::SUNDAY)
            ->addDays((int) config('game.titan.day'))
            ->setTime((int) config('game.titan.hour'), 0);

        if ($slot->copy()->addMinutes($this->duration()) <= Carbon::now()) {
            $slot->addWeek();
        }

        return $slot->setTimezone(config('app.timezone'));
    }

    /**
     * Open the rifts.
     *
     * @return Titan|null
     */
    public function start(?Carbon $endedAt = null)
    {
        if (Universe::isSeason() || $this->current()) {
            return null;
        }

        $last = Titan::orderByDesc('id')->first();
        $level = max(1, ($last?->level ?? 1) + match ($last?->state) {
            Titan::STATE_WON => 1,
            Titan::STATE_LOST => -1,
            default => 0,
        });

        $strength = $this->enemyManager->activeUsers()
            ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS))
            ->get()
            ->sum(fn (User $user) => static::STRENGTH * max(1, $user->level) ** 1.5);

        $health = max(1000, (int) round(
            $strength * (1 + static::LEVEL_FACTOR * ($level - 1)) * config('game.titan.strength_factor')
        ));

        $titan = Titan::create([
            'level' => $level,
            'health' => $health,
            'max_health' => $health,
            'ended_at' => $endedAt ?? Carbon::now()->addMinutes($this->duration()),
        ]);

        $values = ['name' => $titan->name, 'time' => $this->time($titan->ended_at)];

        $this->enemyManager->activeUsers()->with('capital')->chunkById(200, function ($users) use ($titan, $values) {
            foreach ($users as $user) {
                $this->enemyManager->spawnRift($titan, $user);
                $this->tell($user, trans('messages.titan.message.start', $values));
            }
        });

        $this->push('start', $values);
        app(NewsManager::class)->write('titan', 'banner-titan', $values);

        return $titan;
    }

    /**
     * Lock the titan during a battle, because many players attack at once.
     */
    public function lock(Enemy $enemy)
    {
        $titan = Titan::whereKey($enemy->titan_id)->lockForUpdate()->first();

        $enemy->health = $titan?->isRunning() ? $titan->health : 0;
        $enemy->setRelation('titan', $titan);
    }

    /**
     * Save the new strength. The cronjob gives the rewards after the last hit,
     * so no battle has to wait for the rifts of the others.
     */
    public function hit(Enemy $enemy)
    {
        if ($enemy->titan?->isRunning()) {
            $enemy->titan->update(['health' => $enemy->health]);
        }
    }

    /**
     * Remember the damage of a player.
     */
    public function score(Enemy $enemy, User $user, $damage)
    {
        $score = $enemy->titan->scores()->firstOrNew(['user_id' => $user->id]);
        $score->damage = (int) $score->damage + $damage;
        $score->save();
    }

    /**
     * Get the damage which is needed for solarion.
     *
     * @return int
     */
    public function minimum(User $user)
    {
        return static::MIN_DAMAGE * max(1, $user->level);
    }

    /**
     * Get everything for the page.
     *
     * @return array|null
     */
    public function state(User $user)
    {
        if (Universe::isSeason()) {
            return null;
        }

        $titan = $this->current();
        $isRunning = (bool) $titan?->isRunning();
        $last = $titan ?? Titan::orderByDesc('id')->first();
        $rift = $isRunning ? $this->rift($titan, $user) : null;
        $slot = static::isEnabled() ? $this->slot() : null;

        // The titan can be defeated before the end of the evening.
        if ($slot && ! $isRunning && $slot <= Carbon::now()) {
            $slot = $last && $last->created_at >= $slot ? $slot->addWeek() : $slot;
        }

        $scores = $last ? $last->scores()->with('user')->orderByDesc('damage')->orderBy('id')->get() : collect();

        return [
            'is_running' => $isRunning,
            'seconds' => $isRunning ? $this->seconds($titan->ended_at) : ($slot ? $this->seconds($slot) : null),
            'starts_at' => ! $isRunning && $slot ? $this->time($slot, true) : null,
            'rift' => $rift ? $this->enemyManager->transform($rift, $user) : null,
            'minimum' => $this->minimum($user),
            'last' => $last ? [
                'name' => $last->name,
                'level' => $last->level,
                'is_won' => $last->state === Titan::STATE_WON || $last->health < 1,
                'health' => $last->health,
                'max_health' => $last->max_health,
                'count' => $scores->count(),
                'damage' => (int) $scores->firstWhere('user_id', $user->id)?->damage,
            ] : null,
            'ranking' => $scores->take(static::RANKING_COUNT)->map(fn ($score) => [
                'username' => $score->user->username,
                'damage' => $score->damage,
                'is_own' => $score->user_id === $user->id,
            ])->values()->all(),
        ];
    }

    /**
     * Get the note for the events of the galaxy.
     *
     * @return array|null
     */
    public function event()
    {
        $titan = $this->current();
        $isRunning = (bool) $titan?->isRunning();

        if (! $isRunning && ($titan || ! static::isEnabled())) {
            return null;
        }

        $slot = $isRunning ? $titan->created_at : $this->slot();

        if (! $isRunning && ($slot <= Carbon::now() || $slot > Carbon::now()->addHours(static::NOTE_HOURS))) {
            return null;
        }

        return [
            'id' => 'titan-'.($titan?->id ?? $slot->timestamp),
            'name' => $isRunning ? $titan->name : trans('messages.titan.title'),
            'description' => trans('messages.titan.banner'),
            'icon' => 'fa-dragon',
            'image' => NewsManager::image('titan'),
            'is_running' => $isRunning,
            'is_note' => true,
            'starts_at' => $slot->toDateTimeString(),
            'ended_at' => ($isRunning ? $titan->ended_at : $slot->copy()->addMinutes($this->duration()))->toDateTimeString(),
        ];
    }

    /**
     * Close the rifts and give the rewards.
     */
    protected function finish(Titan $titan)
    {
        $isWon = $titan->health < 1;

        $scores = DB::transaction(function () use ($titan, $isWon) {
            // The last battles are over as soon as the row is ours.
            $titan = Titan::whereKey($titan->id)->lockForUpdate()->first();

            if ($titan->state !== Titan::STATE_RUNNING) {
                return null;
            }

            $titan->update([
                'state' => $isWon ? Titan::STATE_WON : Titan::STATE_LOST,
                'finished_at' => Carbon::now(),
            ]);

            $scores = $titan->scores()->orderByDesc('damage')->orderBy('id')->get()->values();

            // Always the same order, otherwise two transactions could block each other.
            foreach ($scores->sortBy('user_id') as $place => $score) {
                $this->reward($titan, $score, $place, $isWon);
            }

            return $scores;
        });

        if ($scores === null) {
            return;
        }

        $titan->rifts()->get()->each(function (Enemy $enemy) {
            $enemy->delete();
            event(new PlanetUpdated($enemy->planet_id));

            if ($enemy->user_id) {
                event(new UserUpdated($enemy->user_id));
            }
        });

        app(NewsManager::class)->write($isWon ? 'titan_won' : 'titan_lost', 'banner-titan', [
            'name' => $titan->name,
            'count' => $scores->count(),
            'user' => (string) $scores->first()?->user->username,
        ]);
    }

    protected function reward(Titan $titan, $score, $place, $isWon)
    {
        $user = User::whereKey($score->user_id)->lockForUpdate()->first();
        $factor = ($isWon ? 1 : 0.5) * config('game.titan.reward_factor');
        $hasSolarion = $score->damage >= $this->minimum($user);

        $reward = [
            'energy' => (int) round(4 * $score->damage * $factor),
            'experience' => $hasSolarion ? (int) round(100 * max(1, $user->level) * $factor) : 0,
            'solarion' => $hasSolarion
                ? ($isWon ? static::SOLARION_WON + (static::SOLARION_PLACES[$place] ?? 0) : static::SOLARION_LOST)
                : 0,
        ];

        $user->update([
            'energy' => $user->energy + $reward['energy'],
            'last_energy_changed' => Carbon::now(),
            'experience' => $user->experience + $reward['experience'],
            'solarion' => $user->solarion + $reward['solarion'],
        ]);

        event(new UserUpdated($user->id));

        if ($user->is_bot) {
            return;
        }

        $number = fn ($value) => number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');

        $this->tell($user, trans('messages.titan.message.'.($isWon ? 'won' : 'lost'), [
            'name' => $titan->name,
            'damage' => $number($score->damage),
            'place' => $place + 1,
            'energy' => $number($reward['energy']),
            'experience' => $number($reward['experience']),
            'solarion' => $reward['solarion'],
        ]));

        if ($isWon) {
            app(TaskManager::class)->track($user, TaskManager::BOSS);
            app(CelebrationManager::class)->boss($user, $titan->name);
        }
    }

    /**
     * Get the rift of the player. New players and lost rifts get another one.
     *
     * @return Enemy|null
     */
    protected function rift(Titan $titan, User $user)
    {
        $find = fn () => $titan->rifts()->where('user_id', $user->id)
            ->whereHas('planet', fn ($query) => $query->whereNull('user_id'))
            ->first();

        return $find() ?? Cache::lock("titan-rift-{$user->id}", 20)->get(
            fn () => $find() ?? ($user->capital ? $this->enemyManager->spawnRift($titan, $user) : null)
        ) ?: null;
    }

    /**
     * Write to the devices of the players who want it.
     */
    protected function push($type, array $values)
    {
        $manager = app(PushManager::class);

        User::whereKey($manager->wantedBy('event'))->where('is_enabled', true)->get()->each(fn (User $user) => $manager->notify(
            $user, 'event', trans("messages.titan.push.{$type}"), trans("messages.titan.push.{$type}_text", $values)
        ));
    }

    protected function tell(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function duration()
    {
        return max(10, (int) config('game.titan.duration'));
    }

    protected function seconds(Carbon $date)
    {
        return max(0, (int) Carbon::now()->diffInSeconds($date));
    }

    protected function time(Carbon $date, $hasDay = false)
    {
        return $date->copy()->setTimezone(config('game.admin_timezone'))->locale(app()->getLocale())
            ->translatedFormat($hasDay ? 'l, d.m. H:i' : 'H:i');
    }
}
