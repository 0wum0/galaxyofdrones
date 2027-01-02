<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Tournament;
use App\Models\TournamentScore;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Language;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The tournament of the week. Every week another goal counts, and the best
 * players win a cup. The stages are for everybody. It belongs to the main game.
 */
class TournamentManager
{
    /**
     * A battle which was won against a defended planet of another player.
     */
    const BATTLE = 'battle';

    /**
     * The goals with their icon and the points of the stages. The names are
     * the activities which the TaskManager counts.
     */
    const TYPES = [
        TaskManager::PIRATE => ['fa-skull-crossbones', [3, 10, 25]],
        TaskManager::BUILD => ['fa-hammer', [5, 15, 40]],
        TaskManager::TRAIN => ['fa-rocket', [30, 150, 600]],
        TaskManager::MISSION => ['fa-clipboard-check', [2, 6, 15]],
        TaskManager::EXPEDITION => ['fa-compass', [2, 5, 12]],
        self::BATTLE => ['fa-crosshairs', [1, 4, 10]],
    ];

    /**
     * The energy (a multiple of the level) and the solarion of the stages.
     */
    const STAGES = [[4, 0], [8, 1], [16, 2]];

    /**
     * The same for the places. The last one is for everybody else.
     */
    const PLACES = [
        1 => [60, 10],
        2 => [40, 6],
        3 => [25, 4],
        10 => [12, 2],
        0 => [4, 0],
    ];

    const CUPS = 3;

    const PAGE_SIZE = 10;

    const HISTORY_COUNT = 5;

    /**
     * A goal comes back after this number of other goals.
     */
    const PAUSE = 3;

    /**
     * A shorter tournament goes on until the end of the next week.
     */
    const MIN_DAYS = 2;

    /**
     * Get the tournament which is running.
     *
     * @return Tournament|null
     */
    public function current()
    {
        return Universe::isSeason() ? null : Tournament::whereNull('finished_at')
            ->where('starts_at', '<=', Carbon::now())
            ->where('ended_at', '>', Carbon::now())
            ->orderBy('id')
            ->first();
    }

    /**
     * Count an activity of a player.
     */
    public function score(User $user, $type, $amount = 1)
    {
        if ($user->is_bot || $amount < 1 || ! isset(static::TYPES[$type])) {
            return;
        }

        $tournament = $this->current();

        if (! $tournament || $tournament->type !== $type) {
            return;
        }

        $keys = ['tournament_id' => $tournament->id, 'user_id' => $user->id];

        TournamentScore::insertOrIgnore($keys + ['created_at' => Carbon::now()]);
        TournamentScore::where($keys)->increment('points', (int) $amount, ['reached_at' => Carbon::now()]);
    }

    /**
     * Finish the old tournament and start the next one.
     */
    public function run()
    {
        if (Universe::isSeason()) {
            return;
        }

        // Two cronjobs at the same time must not create two tournaments.
        Cache::lock('tournaments', 60)->get(function () {
            Tournament::whereNull('finished_at')
                ->where('ended_at', '<=', Carbon::now())
                ->orderBy('id')
                ->get()
                ->each(fn (Tournament $tournament) => $this->finish($tournament));

            if (config('game.tournament.is_enabled') && ! Tournament::whereNull('finished_at')->exists()) {
                $this->start();
            }
        });
    }

    /**
     * Get the short note for the edge of the screen.
     *
     * @return array|null
     */
    public function summary(User $user)
    {
        $tournament = $this->current();

        if (! $tournament) {
            return null;
        }

        $score = $this->own($tournament, $user);

        return $this->item($tournament) + [
            'points' => $score?->points ?? 0,
            'place' => $score ? $this->place($tournament, $score) : null,
            'is_claimable' => $score && $this->reachedStage($tournament, $score) > $score->stage,
        ];
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $tournament = $this->current();

        return [
            'tournament' => $tournament ? $this->item($tournament) : null,
            'history' => Universe::isSeason() ? [] : $this->history(),
        ] + ($tournament ? $this->details($tournament, $user) : []);
    }

    /**
     * Claim all stages which are reached.
     */
    public function claim(User $user)
    {
        $tournament = $this->current();

        if (! $tournament) {
            throw new BadRequestHttpException();
        }

        DB::transaction(function () use ($tournament, $user) {
            // The lock prevents that a reward is claimed twice.
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $score = $this->own($tournament, $user);
            $stage = $score ? $this->reachedStage($tournament, $score) : 0;

            // The stages which are left are paid at the end of the tournament.
            if (! $score || $stage <= $score->stage || Tournament::whereKey($tournament->id)->value('finished_at')) {
                throw new BadRequestHttpException();
            }

            $this->pay($user, $this->stageReward($user, $score->stage, $stage));
            $score->update(['stage' => $stage]);
        });

        event(new UserUpdated($user->id));
    }

    /**
     * Get the cups of a player, the newest first.
     *
     * @return array
     */
    public function cups($userId)
    {
        return Universe::inMain(function () use ($userId) {
            $scores = TournamentScore::with('tournament')
                ->where('user_id', $userId)
                ->whereBetween('place', [1, static::CUPS])
                ->orderByDesc('tournament_id')
                ->get();

            return $scores->map(fn (TournamentScore $score) => [
                'id' => $score->id,
                'place' => $score->place,
                'image' => NewsManager::image("cup-{$score->place}"),
                'name' => $score->tournament->name,
                'points' => $score->points,
                'day' => $this->day($score->tournament->ended_at),
            ])->all();
        });
    }

    /**
     * Start a tournament which ends with the week.
     */
    protected function start()
    {
        $used = Tournament::orderByDesc('id')->limit(static::PAUSE)->pluck('type')->all();
        $types = array_values(array_diff(array_keys(static::TYPES), $used));

        $now = Carbon::now(config('game.admin_timezone'));
        $end = $now->copy()->startOfWeek(Carbon::MONDAY)->addWeek();

        if ($now->diffInDays($end, true) < static::MIN_DAYS) {
            $end->addWeek();
        }

        $tournament = Tournament::create([
            'type' => $types[array_rand($types)],
            'starts_at' => Carbon::now(),
            'ended_at' => $end->utc(),
        ]);

        app(NewsManager::class)->write('tournament', 'banner-tournament', [
            'goal' => ["messages.tournament.types.{$tournament->type}.name"],
        ]);

        $this->refresh();
    }

    /**
     * Give the cups and the rewards.
     */
    protected function finish(Tournament $tournament)
    {
        $scores = DB::transaction(function () use ($tournament) {
            // A second call must not pay again.
            if (! Tournament::whereKey($tournament->id)->whereNull('finished_at')->update(['finished_at' => Carbon::now()])) {
                return collect();
            }

            return $this->ranking($tournament)->get()->values()->map(function (TournamentScore $score, $i) use ($tournament) {
                $user = User::whereKey($score->user_id)->lockForUpdate()->first();
                // The player could have claimed a stage in the meantime.
                $score = TournamentScore::whereKey($score->id)->lockForUpdate()->first();
                $stage = $this->reachedStage($tournament, $score);
                $left = $this->stageReward($user, $score->stage, $stage);
                $place = $this->placeReward($user, $i + 1);
                $reward = ['energy' => $left['energy'] + $place['energy'], 'solarion' => $left['solarion'] + $place['solarion']];

                $this->pay($user, $reward);
                $score->update(['place' => $i + 1, 'stage' => $stage]);

                return $score->setRelation('user', $user)->setAttribute('reward', $reward);
            });
        });

        $scores->each(fn (TournamentScore $score) => $this->congratulate($tournament, $score));

        if ($winner = $scores->first()) {
            app(NewsManager::class)->write('tournament_end', 'cup-1', [
                'user' => $winner->user->username,
                'goal' => ["messages.tournament.types.{$tournament->type}.name"],
                'points' => $winner->points,
                'count' => $scores->count(),
            ]);
        }

        $this->refresh();
    }

    /**
     * Tell the player how it has ended.
     */
    protected function congratulate(Tournament $tournament, TournamentScore $score)
    {
        $user = $score->user;
        $hasCup = $score->place <= static::CUPS;

        $text = trans('messages.tournament.'.($hasCup ? 'message_cup' : 'message'), [
            'name' => $tournament->name,
            'place' => $score->place,
            'points' => $this->number($score->points),
            'cup' => trans("messages.tournament.cups.{$score->place}"),
            'energy' => $this->number($score->reward['energy']),
            'solarion' => $score->reward['solarion'],
        ]);

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);
        $user->notify(new MessageSended($message->id, false));

        if ($hasCup) {
            app(CelebrationManager::class)->cup($user, $score->place, $tournament->name);
        }

        event(new UserUpdated($user->id));
    }

    /**
     * The open pages show another tournament now.
     */
    protected function refresh()
    {
        User::whereNotNull('started_at')->where('is_bot', false)->toBase()->increment('sync_version');
    }

    /**
     * Get the players, the best first. Banned players cannot win.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function ranking(Tournament $tournament)
    {
        return TournamentScore::where('tournament_id', $tournament->id)
            ->where('points', '>', 0)
            ->whereHas('user', fn ($query) => $query->where('is_enabled', true)->where('is_bot', false))
            ->orderByDesc('points')
            ->orderBy('reached_at')
            ->orderBy('id');
    }

    /**
     * @return TournamentScore|null
     */
    protected function own(Tournament $tournament, User $user)
    {
        return TournamentScore::where('tournament_id', $tournament->id)
            ->where('user_id', $user->id)
            ->where('points', '>', 0)
            ->first();
    }

    /**
     * Get the current place, the order is the same as in the ranking.
     *
     * @return int
     */
    protected function place(Tournament $tournament, TournamentScore $score)
    {
        return 1 + $this->ranking($tournament)->where(fn ($query) => $query
            ->where('points', '>', $score->points)
            ->orWhere(fn ($query) => $query->where('points', $score->points)->where(fn ($query) => $query
                ->where('reached_at', '<', $score->reached_at)
                ->orWhere(fn ($query) => $query->where('reached_at', $score->reached_at)->where('id', '<', $score->id))
            ))
        )->count();
    }

    /**
     * @return array
     */
    protected function item(Tournament $tournament)
    {
        [$icon] = static::TYPES[$tournament->type];

        return [
            'id' => $tournament->id,
            'type' => $tournament->type,
            'name' => $tournament->name,
            'goal' => trans("messages.tournament.types.{$tournament->type}.goal"),
            'tip' => trans("messages.tournament.types.{$tournament->type}.tip"),
            'icon' => $icon,
            'image' => $this->image($tournament),
            'ended_at' => $tournament->ended_at->toDateTimeString(),
        ];
    }

    /**
     * Get the players, the stages and the rewards of the running tournament.
     *
     * @return array
     */
    protected function details(Tournament $tournament, User $user)
    {
        $score = $this->own($tournament, $user);
        $players = $this->ranking($tournament)->with('user.alliance')->limit(static::PAGE_SIZE)->get()->values();
        $reached = $score ? $this->reachedStage($tournament, $score) : 0;

        return [
            'players' => $players->map(fn (TournamentScore $score, $i) => $this->player($score, $i + 1))->all(),
            'player_count' => $this->ranking($tournament)->count(),
            'me' => $score ? $this->player($score->setRelation('user', $user), $this->place($tournament, $score)) : null,
            'is_claimable' => $score && $reached > $score->stage,
            'stages' => array_map(fn ($i, $target) => [
                'stage' => $i + 1,
                'image' => NewsManager::image('stage-'.($i + 1)),
                'target' => $target,
                'is_reached' => $i < $reached,
                'is_claimed' => $score && $i < $score->stage,
                'reward' => $this->stageReward($user, $i, $i + 1),
            ], array_keys($this->targets($tournament)), $this->targets($tournament)),
            'rewards' => array_map(fn ($place) => [
                'place' => $place,
                'image' => $place && $place <= static::CUPS ? NewsManager::image("cup-{$place}") : null,
                'reward' => $this->placeReward($user, $place ?: PHP_INT_MAX),
            ], array_keys(static::PLACES)),
        ];
    }

    /**
     * @return array
     */
    protected function player(TournamentScore $score, $place)
    {
        return [
            'user_id' => $score->user_id,
            'username' => $score->user->username,
            'alliance' => $score->user->alliance?->tag,
            'avatar' => $score->user->avatar(),
            'frame' => SkinManager::chosen($score->user, SkinManager::FRAME),
            'role' => $score->user->teamRank(),
            'level' => $score->user->level,
            'place' => $place,
            'points' => $score->points,
        ];
    }

    /**
     * Get the winners of the last weeks.
     *
     * @return array
     */
    protected function history()
    {
        return Tournament::whereNotNull('finished_at')
            ->whereHas('scores', fn ($query) => $query->where('place', 1))
            ->with(['scores' => fn ($query) => $query->whereBetween('place', [1, static::CUPS])->orderBy('place')->with('user.alliance')])
            ->orderByDesc('id')
            ->limit(static::HISTORY_COUNT)
            ->get()
            ->map(fn (Tournament $tournament) => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'image' => $this->image($tournament),
                'day' => $this->day($tournament->ended_at),
                'players' => $tournament->scores->map(fn (TournamentScore $score) => $this->player($score, $score->place) + [
                    'cup' => NewsManager::image("cup-{$score->place}"),
                ])->all(),
            ])->all();
    }

    /**
     * @return string
     */
    protected function image(Tournament $tournament)
    {
        return NewsManager::image("achievement-{$tournament->type}");
    }

    /**
     * @return array
     */
    protected function targets(Tournament $tournament)
    {
        return static::TYPES[$tournament->type][1];
    }

    /**
     * Get the number of the stages which are reached.
     *
     * @return int
     */
    protected function reachedStage(Tournament $tournament, TournamentScore $score)
    {
        return count(array_filter($this->targets($tournament), fn ($target) => $score->points >= $target));
    }

    /**
     * Get the reward of all stages between two of them.
     *
     * @return array
     */
    protected function stageReward(User $user, $from, $to)
    {
        $stages = array_slice(static::STAGES, $from, max(0, $to - $from));

        return $this->reward($user, array_sum(array_column($stages, 0)), array_sum(array_column($stages, 1)));
    }

    /**
     * @return array
     */
    protected function placeReward(User $user, $place)
    {
        foreach (static::PLACES as $last => $reward) {
            if ($place <= $last || ! $last) {
                return $this->reward($user, ...$reward);
            }
        }
    }

    /**
     * Get the reward, higher levels need more energy.
     *
     * @return array
     */
    protected function reward(User $user, $energy, $solarion)
    {
        $factor = config('game.tournament.reward_factor');

        return [
            'energy' => (int) round((150 + 50 * $user->level) * $energy * $factor),
            'solarion' => (int) round($solarion * $factor),
        ];
    }

    protected function pay(User $user, array $reward)
    {
        $user->update([
            'energy' => $user->energy + $reward['energy'],
            'last_energy_changed' => Carbon::now(),
            'solarion' => $user->solarion + $reward['solarion'],
        ]);
    }

    /**
     * @return string
     */
    protected function day(Carbon $time)
    {
        // The end is the first second after the last day.
        return $time->copy()->subSecond()->setTimezone(config('game.admin_timezone'))->format('d.m.Y');
    }

    protected function number($value)
    {
        return Language::number($value);
    }
}
