<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\AllianceWar;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The wars between two alliances. For some days every battle between their
 * members brings points, and the winner gets loot.
 */
class WarManager
{
    /**
     * The points for a won attack and for a conquered planet. The destroyed
     * drones count with their supply.
     */
    const WIN = 25;
    const OCCUPY = 100;

    /**
     * An attack on the same planet only brings the bonus again after this time.
     */
    const REPEAT_HOURS = 24;

    /**
     * Who was away for so long does not pay.
     */
    const ACTIVE_DAYS = 14;

    /**
     * The solarion for everybody who fought for the winner.
     */
    const SOLARION = 3;

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.war.is_enabled') && ! Universe::isSeason();
    }

    /**
     * Get the open war of the alliance: announced or running.
     *
     * @return AllianceWar|null
     */
    public function current($allianceId)
    {
        return $allianceId && ! Universe::isSeason()
            ? AllianceWar::ofAlliance($allianceId)->whereNull('finished_at')->orderBy('id')->first()
            : null;
    }

    /**
     * Would a battle between the players count?
     *
     * @return bool
     */
    public function isEnemy(User $user, ?User $other)
    {
        if (! $other || ! $user->alliance_id || ! $other->alliance_id || $user->alliance_id == $other->alliance_id) {
            return false;
        }

        $war = $this->current($user->alliance_id);

        return $war && $war->isRunning() && $war->sideOf($other->alliance_id)
            && $this->mayFight($war, $user) && $this->mayFight($war, $other);
    }

    /**
     * Declare war on another alliance.
     *
     * @return AllianceWar
     */
    public function declare(User $user, Alliance $target)
    {
        return DB::transaction(function () use ($user, $target) {
            // Always in the same order, so two declarations do not wait for each other.
            $alliances = Alliance::whereKey([$user->alliance_id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $alliance = $alliances->get($user->alliance_id);
            $target = $alliances->get($target->id);

            if (! static::isEnabled() || ! $alliance || ! $target || $user->alliance_role < Alliance::ROLE_OFFICER) {
                throw new BadRequestHttpException();
            }

            if ($reason = $this->obstacle($alliance, $target)) {
                throw ValidationException::withMessages(['alliance' => trans("messages.war.obstacle.{$reason}")]);
            }

            $startsAt = Carbon::now()->addHours((int) config('game.war.warning_hours'));

            $war = AllianceWar::create([
                'attacker_id' => $alliance->id,
                'defender_id' => $target->id,
                'attacker_name' => "[{$alliance->tag}] {$alliance->name}",
                'defender_name' => "[{$target->tag}] {$target->name}",
                'started_at' => $startsAt,
                'ended_at' => $startsAt->copy()->addDays((int) config('game.war.days')),
            ]);

            foreach ([AllianceWar::ATTACKER, AllianceWar::DEFENDER] as $side) {
                $this->tell($war, $side, "declared_{$side}", 'war_declared', ['datetime' => $this->format($startsAt)]);
            }

            app(NewsManager::class)->write('war', 'news-war', ['attacker' => $war->attacker_name, 'defender' => $war->defender_name]);

            return $war;
        });
    }

    /**
     * Get the reason why there can be no war.
     *
     * @return string|null
     */
    public function obstacle(Alliance $alliance, Alliance $target)
    {
        if ($alliance->is($target)) {
            return 'own';
        }

        if ($this->current($alliance->id)) {
            return 'busy';
        }

        if ($this->current($target->id)) {
            return 'target_busy';
        }

        if ($this->pauseUntil($alliance->id)) {
            return 'pause';
        }

        if ($this->pauseUntil($target->id)) {
            return 'target_pause';
        }

        // The big ones should not hunt the small ones.
        return $this->strength($alliance) > $this->strength($target) * config('game.war.max_factor') ? 'weaker' : null;
    }

    /**
     * After a war there is some peace.
     *
     * @return Carbon|null
     */
    public function pauseUntil($allianceId)
    {
        $finishedAt = AllianceWar::ofAlliance($allianceId)->max('finished_at');
        $until = $finishedAt ? Carbon::parse($finishedAt)->addDays((int) config('game.war.pause_days')) : null;

        return $until?->isFuture() ? $until : null;
    }

    /**
     * Give up. The other alliance wins at once.
     */
    public function surrender(User $user)
    {
        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->firstOrFail();
            $war = $this->current($user->alliance_id);

            if (! $war || $user->alliance_role < Alliance::ROLE_LEADER) {
                throw new BadRequestHttpException();
            }

            $this->finish($war, AllianceWar::opposite($war->sideOf($user->alliance_id)));
        });
    }

    /**
     * An alliance is dissolved. The other one wins, but there is nothing to
     * get.
     */
    public function dissolve(Alliance $alliance)
    {
        if ($war = $this->current($alliance->id)) {
            $this->finish($war, AllianceWar::opposite($war->sideOf($alliance->id)), false);
        }
    }

    /**
     * Count a battle about a planet.
     */
    public function score(BattleLog $battleLog, $isOccupied = false)
    {
        $attacker = $battleLog->attacker;
        $defender = $battleLog->defender;

        if (! static::isEnabled() || ! $attacker || ! $defender || ! $this->isEnemy($attacker, $defender)) {
            return;
        }

        $value = fn ($units) => (int) $units->sum(fn (Unit $unit) => $unit->pivot->losses * $unit->supply);
        $hasWon = $battleLog->winner == BattleLog::WINNER_ATTACKER;

        $points = [
            $attacker->id => $value($battleLog->defenderUnits()->get())
                + ($hasWon && ! $this->isRepeated($battleLog, $attacker) ? static::WIN : 0)
                + ($isOccupied ? static::OCCUPY : 0),
            $defender->id => $value($battleLog->attackerUnits()->get()),
        ];

        $war = $this->current($attacker->alliance_id);

        foreach ([$attacker, $defender] as $user) {
            if ($points[$user->id] < 1) {
                continue;
            }

            $side = $war->sideOf($user->alliance_id);

            $score = $war->scores()->firstOrCreate(['user_id' => $user->id], ['is_attacker' => $side === AllianceWar::ATTACKER]);
            $score->increment('points', $points[$user->id]);
            $war->increment("{$side}_points", $points[$user->id]);
        }
    }

    /**
     * Start and finish the wars.
     *
     * @return int
     */
    public function run()
    {
        if (Universe::isSeason()) {
            return 0;
        }

        $wars = AllianceWar::whereNull('finished_at')->where('started_at', '<=', Carbon::now())
            ->where(fn ($query) => $query->where('is_announced', false)->orWhere('ended_at', '<=', Carbon::now()))
            ->orderBy('id')->get();

        foreach ($wars as $war) {
            DB::transaction(function () use ($war) {
                if (! $war->is_announced) {
                    $war->update(['is_announced' => true]);

                    foreach ([AllianceWar::ATTACKER, AllianceWar::DEFENDER] as $side) {
                        $this->tell($war, $side, 'started', 'war_started', ['datetime' => $this->format($war->ended_at)]);
                    }
                }

                if ($war->ended_at->isPast()) {
                    $this->finish($war);
                }
            });
        }

        return $wars->count();
    }

    /**
     * Get everything the member of an alliance sees.
     *
     * @return array
     */
    public function state(User $user, $search = null)
    {
        $alliance = $user->alliance;
        $war = $this->current($alliance->id);
        $pause = $this->pauseUntil($alliance->id);

        return [
            'is_enabled' => static::isEnabled(),
            'days' => (int) config('game.war.days'),
            'can_declare' => ! $war && ! $pause && $user->alliance_role >= Alliance::ROLE_OFFICER,
            'can_surrender' => $war && $user->alliance_role >= Alliance::ROLE_LEADER,
            'may_fight' => ! $war || $this->mayFight($war, $user),
            'pause_until' => $pause?->toDateTimeString(),
            'war' => $war ? $this->transform($war, $alliance->id) + [
                'is_running' => $war->isRunning(),
                'started_at' => $war->started_at->toDateTimeString(),
                'ended_at' => $war->ended_at->toDateTimeString(),
                'fighters' => $war->scores()->with('user')->orderByDesc('points')->orderBy('id')->limit(10)->get()->map(fn ($score) => [
                    'username' => $score->user->username,
                    'points' => $score->points,
                    'is_own_side' => $score->is_attacker === ($war->sideOf($alliance->id) === AllianceWar::ATTACKER),
                    'is_own' => $score->user_id == $user->id,
                ]),
            ] : null,
            'targets' => ! $war && ! $pause ? $this->targets($alliance, $search) : [],
            'history' => AllianceWar::ofAlliance($alliance->id)->whereNotNull('finished_at')->orderByDesc('finished_at')->limit(5)->get()
                ->map(fn (AllianceWar $war) => $this->transform($war, $alliance->id) + [
                    'id' => $war->id,
                    'result' => $war->winner === AllianceWar::DRAW ? 'draw' : ($war->winner === $war->sideOf($alliance->id) ? 'won' : 'lost'),
                    'loot' => $war->loot,
                    'finished_at' => $war->finished_at->toDateTimeString(),
                ]),
        ];
    }

    /**
     * Finish the war and share the loot.
     */
    protected function finish(AllianceWar $war, $winner = null, $hasLoot = true)
    {
        $war = AllianceWar::whereKey($war->id)->lockForUpdate()->first();

        if (! $war || $war->finished_at) {
            return;
        }

        $winner ??= match (true) {
            $war->attacker_points > $war->defender_points => AllianceWar::ATTACKER,
            $war->attacker_points < $war->defender_points => AllianceWar::DEFENDER,
            default => AllianceWar::DRAW,
        };

        // Nobody can earn anything if the war has not started.
        $hasStarted = $war->started_at->isPast();
        $rewards = $winner !== AllianceWar::DRAW && $hasStarted ? $this->share($war, $winner, $hasLoot) : ['pool' => 0, 'users' => collect()];

        $war->update(['winner' => $winner, 'finished_at' => Carbon::now(), 'loot' => $rewards['pool']]);

        foreach ([AllianceWar::ATTACKER, AllianceWar::DEFENDER] as $side) {
            $result = $winner === AllianceWar::DRAW ? 'draw' : ($winner === $side ? 'won' : 'lost');

            $this->tell($war, $side, $result, "war_{$result}", [
                'own' => $this->number($war->{"{$side}_points"}),
                'enemy' => $this->number($war->{AllianceWar::opposite($side).'_points'}),
            ], $rewards['users']);
        }

        if ($hasStarted) {
            app(NewsManager::class)->write($winner === AllianceWar::DRAW ? 'war_draw' : 'war_end', $winner === AllianceWar::DRAW ? 'news-war' : 'news-war-won', [
                'winner' => $war->{($winner === AllianceWar::DRAW ? AllianceWar::ATTACKER : $winner).'_name'},
                'loser' => $war->{($winner === AllianceWar::DRAW ? AllianceWar::DEFENDER : AllianceWar::opposite($winner)).'_name'},
            ]);
        }
    }

    /**
     * Take the loot from the losers and give it to the winners.
     *
     * @return array
     */
    protected function share(AllianceWar $war, $winner, $hasLoot)
    {
        $scores = $war->scores()->get()->keyBy('user_id');
        $winnerId = $war->{"{$winner}_id"};
        $loserId = $war->{AllianceWar::opposite($winner).'_id'};

        // Who leaves the alliance just before the end still pays.
        $fighters = $scores->where('is_attacker', $winner !== AllianceWar::ATTACKER)->keys();

        // Always in the same order, so two transactions do not wait for each other.
        $users = User::where(fn ($query) => $query->whereIn('alliance_id', [$winnerId, $loserId])->orWhereIn('id', $fighters))
            ->where('is_bot', false)->orderBy('id')->lockForUpdate()->get();

        $pool = 0;

        foreach ($hasLoot ? $users : [] as $user) {
            $isLoser = $fighters->contains($user->id) || ($user->alliance_id == $loserId && $this->mayFight($war, $user));

            if (! $isLoser || $user->alliance_id == $winnerId || $user->isOnVacation()
                || app(FairnessManager::class)->isNewcomer($user)
                || ! $user->last_login || $user->last_login < Carbon::now()->subDays(static::ACTIVE_DAYS)) {
                continue;
            }

            $amount = (int) min($user->energy * config('game.war.loot_rate') / 100, config('game.war.loot_max') * $user->level);

            if ($amount > 0) {
                $user->update(['energy' => $user->energy - $amount, 'last_energy_changed' => Carbon::now()]);
                $pool += $amount;
            }
        }

        $winners = $users->filter(fn (User $user) => $user->alliance_id == $winnerId && ($scores->get($user->id)?->points ?? 0) > 0);
        $total = max(1, $winners->sum(fn (User $user) => $scores->get($user->id)->points));
        $factor = config('game.war.reward_factor');
        $rewards = collect();

        foreach ($winners as $user) {
            $reward = [
                'energy' => (int) floor($pool * $scores->get($user->id)->points / $total) + (int) round(500 * $user->level * $factor),
                'experience' => (int) round(60 * $user->level * $factor),
                'solarion' => static::SOLARION,
            ];

            $user->update([
                'energy' => $user->energy + $reward['energy'],
                'last_energy_changed' => Carbon::now(),
                'experience' => $user->experience + $reward['experience'],
                'solarion' => $user->solarion + $reward['solarion'],
            ]);

            app(CelebrationManager::class)->war($user, $war->{AllianceWar::opposite($winner).'_name'});
            $rewards->put($user->id, $reward);
        }

        return ['pool' => $winners->isEmpty() ? 0 : $pool, 'users' => $rewards];
    }

    /**
     * Only who was there before the declaration can fight, so nobody can hire
     * help.
     *
     * @return bool
     */
    protected function mayFight(AllianceWar $war, User $user)
    {
        return $user->alliance_joined_at && Carbon::parse($user->alliance_joined_at)->lte($war->created_at);
    }

    /**
     * Has the alliance won against this planet a short time ago?
     *
     * @return bool
     */
    protected function isRepeated(BattleLog $battleLog, User $attacker)
    {
        return BattleLog::where('end_id', $battleLog->end_id)
            ->whereKeyNot($battleLog->id)
            ->where('type', '!=', BattleLog::TYPE_SCOUT)
            ->where('winner', BattleLog::WINNER_ATTACKER)
            ->where('created_at', '>=', Carbon::now()->subHours(static::REPEAT_HOURS))
            ->whereIn('attacker_id', User::where('alliance_id', $attacker->alliance_id)->select('id'))
            ->exists();
    }

    /**
     * How strong is the alliance? Only the real players count.
     *
     * @return int
     */
    protected function strength(Alliance $alliance)
    {
        return max(1, (int) $alliance->members()->where('is_bot', false)->get()->sum('level'));
    }

    /**
     * Get the alliances the player can choose.
     *
     * @return Collection
     */
    protected function targets(Alliance $alliance, $search)
    {
        return Alliance::whereKeyNot($alliance->id)
            ->when(is_string($search) && trim($search) !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';

                $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('tag', 'like', $like));
            })
            ->withCount('members')
            ->withSum('members', 'experience')
            ->orderByDesc('members_sum_experience')
            ->orderBy('id')
            ->limit(10)
            ->get()
            ->map(function (Alliance $target) use ($alliance) {
                $reason = $this->obstacle($alliance, $target);

                return [
                    'id' => $target->id,
                    'name' => "[{$target->tag}] {$target->name}",
                    'member_count' => $target->members_count,
                    'experience' => (int) $target->members_sum_experience,
                    'obstacle' => $reason ? trans("messages.war.obstacle.{$reason}") : null,
                ];
            });
    }

    /**
     * @return array
     */
    protected function transform(AllianceWar $war, $allianceId)
    {
        $side = $war->sideOf($allianceId);
        $other = AllianceWar::opposite($side);

        return [
            'own' => ['name' => $war->{"{$side}_name"}, 'points' => $war->{"{$side}_points"}],
            'enemy' => ['name' => $war->{"{$other}_name"}, 'points' => $war->{"{$other}_points"}],
        ];
    }

    /**
     * Write to the chat and to all members of one side.
     */
    protected function tell(AllianceWar $war, $side, $text, $event, array $values, ?Collection $rewards = null)
    {
        $alliance = Alliance::find($war->{"{$side}_id"});

        if (! $alliance) {
            return;
        }

        $enemy = $war->{AllianceWar::opposite($side).'_name'};
        $alliance->messages()->create(['event' => $event, 'message' => $enemy]);

        foreach ($alliance->members()->where('is_bot', false)->orderBy('id')->get() as $user) {
            $reward = $rewards?->get($user->id);

            $message = Message::create([
                'recipient_id' => $user->id,
                'message' => trans("messages.war.message.{$text}", ['alliance' => $enemy] + $values)
                    .($reward ? "\n".trans('messages.war.message.reward', array_map($this->number(...), $reward)) : ''),
            ]);

            $user->notify(new MessageSended($message->id, false));
            event(new UserUpdated($user->id));
        }
    }

    protected function format(Carbon $time)
    {
        return $time->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
    }

    protected function number($value)
    {
        return number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');
    }
}
