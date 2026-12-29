<?php

namespace App\Game;

use App\Models\AccountTrace;
use App\Models\AllianceTransfer;
use App\Models\BattleLog;
use App\Models\CheatCase;
use App\Models\CheatSignal;
use App\Models\Message;
use App\Models\PlayerDay;
use App\Models\Referral;
use App\Models\Season;
use App\Models\TeamLog;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Watches for players who cheat. It only collects signs and tells the team, it
 * never punishes anybody. A human always decides.
 */
class WatchManager
{
    /**
     * The points of every rule. One of them alone is only rarely enough.
     */
    const RULES = [
        // Exactly the same time between the actions, like a machine.
        'clock' => 50,
        // More actions than a human can do.
        'speed' => 45,
        // Actions although the game is not open.
        'script' => 40,
        // Nearly the whole day without sleep.
        'marathon' => 40,
        // Many forbidden requests.
        'probe' => 30,
        // Two accounts on the same device.
        'accounts' => 15,
        // One account feeds the other one, only one way.
        'feeding' => 30,
        // One account loses against the other one again and again.
        'farming' => 25,
        // Extreme prices between the same two players.
        'market' => 30,
        // An invited friend on the same device.
        'referral' => 35,
    ];

    /**
     * These rules need two players.
     */
    const PAIRS = ['accounts', 'feeding', 'farming', 'market', 'referral'];

    /**
     * Two accounts of the same device are much more suspicious together.
     */
    const LINKED_BONUS = 30;

    const WATCHED = 30;
    const SUSPICIOUS = 60;
    const STRONG = 100;

    /**
     * The points disappear in this time.
     */
    const DECAY_DAYS = 14;

    /**
     * The days until the signs are deleted.
     */
    const KEEP_DAYS = 30;
    const KEEP_CASES = 180;

    const MEMORY = 60;

    /**
     * The number of accounts on one device which still count as one household.
     */
    const CROWD = 4;

    /**
     * Is the player watched? Bots and the operator are not.
     *
     * @return bool
     */
    public function isWatched(User $user)
    {
        return config('game.watch.is_enabled') && ! $user->is_bot && $user->id !== User::ADMIN_ID && $user->id < Universe::FIRST_BOT_ID;
    }

    /**
     * Remember the device. Nobody can read the address out of the sign.
     */
    public function trace(User $user, $address, $agent)
    {
        if (! $this->isWatched($user) || ! $address) {
            return;
        }

        // One household has one half of an address of version 6.
        if (str_contains($address, ':') && $packed = @inet_pton($address)) {
            $address = bin2hex(substr($packed, 0, 8));
        }

        $hash = substr(hash_hmac('sha256', "{$address}|{$agent}", config('app.key')), 0, 32);

        if (Cache::add("trace-{$user->id}-{$hash}", 1, 3600)) {
            Universe::inMain(fn () => AccountTrace::updateOrCreate(
                ['user_id' => $user->id, 'kind' => 'device', 'hash' => $hash], ['updated_at' => Carbon::now()]
            ));
        }
    }

    /**
     * The player has sent something.
     */
    public function action(User $user, $status)
    {
        if (! $this->isWatched($user)) {
            return;
        }

        $key = "watch-{$user->id}";
        $now = round(microtime(true), 2);

        // The clock of the tests can be changed.
        if (Carbon::hasTestNow()) {
            $now = (float) Carbon::now()->format('U.u');
        }

        $data = Cache::get($key, []) + ['times' => [], 'denied' => [], 'blind' => []];

        if ($status >= 400) {
            // Without enough energy it is only a mistake.
            if (in_array($status, [400, 403, 404, 405])) {
                $data['denied'] = $this->recent([...$data['denied'], $now], $now - 600);
            }
        } else {
            $data['times'] = array_slice([...$data['times'], $now], -static::MEMORY);

            if ($user->seen_at && $user->seen_at->diffInSeconds(Carbon::now()) > 300) {
                $data['blind'] = $this->recent([...$data['blind'], $now], $now - 3600);
            }
        }

        $this->check($user, $data, $now);

        Cache::put($key, $data, 86400);
    }

    protected function check(User $user, array &$data, $now)
    {
        $fast = count($this->recent($data['times'], $now - 20));

        if ($fast >= config('game.watch.max_actions')) {
            $this->raise($user, 'speed', ['count' => $fast, 'seconds' => 20]);
            $data['times'] = [];
        }

        if ($rhythm = $this->rhythm($data['times'])) {
            $this->raise($user, 'clock', $rhythm);
            $data['times'] = [];
        }

        if (count($data['blind']) >= 15) {
            $this->raise($user, 'script', ['count' => count($data['blind'])]);
            $data['blind'] = [];
        }

        if (count($data['denied']) >= 40) {
            $this->raise($user, 'probe', ['count' => count($data['denied'])]);
            $data['denied'] = [];
        }
    }

    protected function recent(array $times, $since)
    {
        return array_values(array_filter($times, fn ($time) => $time > $since));
    }

    /**
     * A human never clicks 40 times with the same pause.
     *
     * @return array|null
     */
    protected function rhythm(array $times)
    {
        $times = array_slice($times, -41);

        if (count($times) < 41) {
            return null;
        }

        $gaps = [];

        foreach (array_slice($times, 1) as $index => $time) {
            $gaps[] = $time - $times[$index];
        }

        $average = array_sum($gaps) / count($gaps);

        if ($average < 1.5) {
            return null;
        }

        $variance = array_sum(array_map(fn ($gap) => ($gap - $average) ** 2, $gaps)) / count($gaps);

        return sqrt($variance) / $average < 0.05
            ? ['count' => count($gaps), 'seconds' => round($average, 1)]
            : null;
    }

    /**
     * A sale with an extreme price. Many of them between the same players move
     * energy or goods to one side.
     */
    public function trade(User $seller, User $buyer, $price, array $range)
    {
        [$min, $max] = $range;

        if (! $this->isWatched($seller) || ! $this->isWatched($buyer) || $max < 500 || ($price < $max * 0.95 && $price > $min * 1.05)) {
            return;
        }

        $winner = $price >= $max * 0.95 ? $seller : $buyer;
        $loser = $winner->is($seller) ? $buyer : $seller;
        $key = "watch-trade-{$winner->id}-{$loser->id}";

        Cache::add($key, 0, 7 * 86400);
        $count = Cache::increment($key);

        if ($count >= 5 || ($count >= 2 && $this->isLinked($winner->id, $loser->id))) {
            $this->raise($winner, 'market', ['count' => $count], $loser->id);
        }
    }

    /**
     * Have both accounts used the same device?
     *
     * @return bool
     */
    public function isLinked($id, $otherId)
    {
        return Universe::inMain(fn () => AccountTrace::where('user_id', $id)
            ->whereIn('hash', AccountTrace::where('user_id', $otherId)->select('hash'))
            ->exists());
    }

    /**
     * Look for everything which can not be seen in one action.
     */
    public function run()
    {
        if (! config('game.watch.is_enabled')) {
            return;
        }

        $this->clear();

        $links = $this->links();

        foreach ($links as [$id, $otherId]) {
            $this->pair('accounts', $id, $otherId);
            $this->pair('accounts', $otherId, $id);
        }

        foreach (Referral::whereNotNull('friend_id')->get() as $referral) {
            if ($this->isPair($links, $referral->user_id, $referral->friend_id)) {
                $this->pair('referral', $referral->user_id, $referral->friend_id);
            }
        }

        $this->marathons();
        $this->exchanges($links);

        if ($season = Season::running()) {
            Universe::inSeason($season, fn () => $this->exchanges($links));
        }

        CheatCase::where('status', CheatCase::OPEN)->with('user')->get()->each(fn (CheatCase $case) => $this->score($case->user_id));
    }

    protected function clear()
    {
        AccountTrace::where('updated_at', '<', Carbon::now()->subDays(static::KEEP_DAYS))->delete();
        CheatSignal::where('updated_at', '<', Carbon::now()->subDays(static::KEEP_DAYS))->delete();
        CheatCase::where('updated_at', '<', Carbon::now()->subDays(static::KEEP_CASES))->delete();
        CheatCase::where('status', CheatCase::OPEN)->whereDoesntHave('signals')->delete();
    }

    /**
     * Get the accounts which have used the same device.
     *
     * @return Collection
     */
    public function links()
    {
        // Many players behind one address, for example in a mobile network or
        // a school, do not say anything.
        $crowds = AccountTrace::query()->toBase()->select('hash')->groupBy('hash')->havingRaw('count(*) > ?', [static::CROWD]);

        return AccountTrace::query()->toBase()
            ->from('account_traces as a')
            ->join('account_traces as b', fn ($join) => $join->on('a.hash', '=', 'b.hash')->on('a.user_id', '<', 'b.user_id'))
            ->whereNotIn('a.hash', $crowds)
            ->select('a.user_id as first', 'b.user_id as second')
            ->distinct()
            ->limit(1000)
            ->get()
            ->map(fn ($row) => [(int) $row->first, (int) $row->second]);
    }

    protected function isPair(Collection $links, $id, $otherId)
    {
        return $links->contains([min($id, $otherId), max($id, $otherId)]);
    }

    protected function marathons()
    {
        $hours = (int) config('game.watch.max_hours');

        PlayerDay::with('user')->where('day', '>=', Carbon::now()->subDays(2)->toDateString())->where('action_hours', '>', 0)->get()
            ->filter(fn (PlayerDay $day) => substr_count(decbin($day->action_hours), '1') >= $hours)
            ->each(fn (PlayerDay $day) => $this->raise($day->user, 'marathon', [
                'count' => substr_count(decbin($day->action_hours), '1'), 'day' => $day->day,
            ]));
    }

    /**
     * Look for gifts and fights which only help one side.
     */
    protected function exchanges(Collection $links)
    {
        $since = Carbon::now()->subDays(7);

        $gifts = AllianceTransfer::query()->toBase()
            ->whereIn('kind', [AllianceTransfer::ENERGY, AllianceTransfer::RESOURCES, AllianceTransfer::UNITS])
            ->where('created_at', '>', $since)
            ->whereNotNull('sender_id')
            ->whereNotNull('recipient_id')
            ->selectRaw('sender_id, recipient_id, sum(value) as total, count(*) as amount')
            ->groupBy('sender_id', 'recipient_id')
            ->get();

        foreach ($gifts as $gift) {
            $isLinked = $this->isPair($links, $gift->sender_id, $gift->recipient_id);
            $limit = config('game.watch.gift_limit') / ($isLinked ? 10 : 1);
            $back = $gifts->where('sender_id', $gift->recipient_id)->where('recipient_id', $gift->sender_id)->sum('total');

            if ($gift->total >= $limit && $back < $gift->total * 0.1) {
                $this->pair('feeding', $gift->recipient_id, $gift->sender_id, ['value' => (int) $gift->total, 'count' => (int) $gift->amount], $isLinked);
            }
        }

        $battles = BattleLog::query()->toBase()
            ->whereIn('type', [BattleLog::TYPE_ATTACK, BattleLog::TYPE_OCCUPY])
            ->where('winner', BattleLog::WINNER_ATTACKER)
            ->where('created_at', '>', $since)
            ->whereNotNull('attacker_id')
            ->whereNotNull('defender_id')
            ->selectRaw('attacker_id, defender_id, count(*) as amount')
            ->groupBy('attacker_id', 'defender_id')
            ->havingRaw('count(*) >= 4')
            ->get();

        foreach ($battles as $battle) {
            $isLinked = $this->isPair($links, $battle->attacker_id, $battle->defender_id);

            if ($isLinked || $battle->amount >= 20) {
                $this->pair('farming', $battle->attacker_id, $battle->defender_id, ['count' => (int) $battle->amount], $isLinked);
            }
        }
    }

    protected function pair($rule, $id, $otherId, array $data = [], $isLinked = false)
    {
        $isSeason = Universe::isSeason();

        Universe::inMain(function () use ($rule, $id, $otherId, $data, $isLinked, $isSeason) {
            $users = User::whereKey([$id, $otherId])->get()->keyBy('id');

            if ($users->count() === 2 && $this->isWatched($users[$id]) && $this->isWatched($users[$otherId])) {
                $this->raise($users[$id], $rule, $data + ['is_linked' => $isLinked], $otherId, $isSeason);
            }
        });
    }

    /**
     * Remember a sign. The same one is only counted.
     */
    public function raise(User $user, $rule, array $data = [], $otherId = null, $isSeason = null)
    {
        $isSeason ??= Universe::isSeason();

        if (! $this->isWatched($user)) {
            return;
        }

        Universe::inMain(function () use ($user, $rule, $data, $otherId, $isSeason) {
            $values = ['user_id' => $user->id, 'rule' => $rule, 'other_id' => $otherId];
            $query = fn () => CheatSignal::where($values);

            // The team has already looked at it.
            if ($query()->where('closed_at', '>', Carbon::now()->subDays($otherId ? static::KEEP_DAYS : 3))->exists()) {
                return;
            }

            $points = static::RULES[$rule] + (empty($data['is_linked']) ? 0 : static::LINKED_BONUS);
            $signal = $query()->whereNull('closed_at')->first();

            if ($signal) {
                $signal->update([
                    'points' => max($points, $signal->points),
                    // The same sign is found by every run.
                    'count' => $signal->count + ($signal->updated_at < Carbon::now()->subHour() || ! $otherId ? 1 : 0),
                    'data' => $data, 'is_season' => $isSeason, 'updated_at' => Carbon::now(),
                ]);
            } else {
                CheatSignal::create($values + ['points' => $points, 'data' => $data, 'is_season' => $isSeason]);
            }

            $this->score($user->id);
        });
    }

    /**
     * Count the points and tell the team if it is necessary.
     *
     * @return CheatCase
     */
    public function score($userId)
    {
        $signals = CheatSignal::with('other')->where('user_id', $userId)->whereNull('closed_at')->get();
        $score = (int) round($signals->sum(fn (CheatSignal $signal) => $this->points($signal)));
        $case = CheatCase::firstOrNew(['user_id' => $userId]);

        // New signs open a closed case again.
        if ($case->exists && $case->status !== CheatCase::OPEN && $case->status !== CheatCase::WATCHED && $signals->isNotEmpty()) {
            $case->fill(['told_score' => 0, 'status' => CheatCase::OPEN, 'action' => null, 'note' => null]);
        }

        $case->score = $score;

        if (! $case->exists) {
            $case->status = CheatCase::OPEN;
            $case->told_score = 0;
        }

        $limit = (int) config('game.watch.limit');
        $isNew = $case->told_score < $limit || ($score >= static::STRONG && $case->told_score < static::STRONG);

        if ($score >= $limit && $isNew) {
            $case->fill(['told_score' => $score, 'told_at' => Carbon::now()])->save();
            $this->tell($case, $signals);
        } elseif ($case->isDirty()) {
            // The points sink every day, but the case only counts as new with a sign.
            $case->timestamps = $case->exists ? false : true;
            $case->save();
        }

        return $case;
    }

    /**
     * The points sink with the time.
     *
     * @return float
     */
    public function points(CheatSignal $signal)
    {
        $age = $signal->updated_at->diffInSeconds(Carbon::now()) / 86400;

        // Again and again is worse than once.
        $repeat = 1 + 0.1 * min(5, in_array($signal->rule, ['accounts', 'referral']) ? 0 : $signal->count - 1);

        return $signal->points * $repeat * max(0, 1 - $age / static::DECAY_DAYS);
    }

    /**
     * Get everybody who can decide.
     *
     * @return Collection
     */
    public function guards()
    {
        return User::where('is_enabled', true)
            ->where(fn ($query) => $query->whereKey(User::ADMIN_ID)->orWhere('role', 'admin'))
            ->get();
    }

    protected function tell(CheatCase $case, Collection $signals)
    {
        $user = User::findOrFail($case->user_id);
        $reasons = $signals->sortByDesc(fn (CheatSignal $signal) => $this->points($signal))
            ->map(fn (CheatSignal $signal) => '• '.$this->describe($signal))
            ->take(5)
            ->implode("\n");

        foreach ($this->guards()->where('id', '!=', $user->id) as $guard) {
            $message = Message::create([
                'recipient_id' => $guard->id,
                'message' => trans('messages.watch.message', ['name' => $user->username, 'score' => $case->score, 'reasons' => $reasons]),
            ]);

            $guard->notify(new MessageSended($message->id, false));
            app(PushManager::class)->notify($guard, 'message', trans('messages.watch.title', ['name' => $user->username]), trans('messages.watch.push', ['score' => $case->score]));
        }
    }

    /**
     * Explain a sign with simple words.
     *
     * @return string
     */
    public function describe(CheatSignal $signal)
    {
        $data = $signal->data ?: [];

        return trans("messages.watch.rules.{$signal->rule}", [
            'count' => $data['count'] ?? $signal->count,
            'seconds' => str_replace('.', ',', (string) ($data['seconds'] ?? '')),
            'value' => number_format($data['value'] ?? 0, 0, ',', '.'),
            'day' => isset($data['day']) ? Carbon::parse($data['day'])->format('d.m.Y') : '',
            'other' => $signal->other?->username ?? '–',
        ]).(empty($data['is_linked']) ? '' : ' '.trans('messages.watch.linked'));
    }

    /**
     * Get the open cases, the worst ones are first.
     *
     * @return Collection
     */
    public function cases($min = self::WATCHED)
    {
        return CheatCase::with('user', 'signals.other')
            ->whereIn('status', [CheatCase::OPEN, CheatCase::WATCHED])
            ->where('score', '>=', $min)
            ->orderByDesc('score')
            ->limit(100)
            ->get();
    }

    /**
     * Count the cases somebody has to look at.
     *
     * @return int
     */
    public function openCount()
    {
        return CheatCase::where('status', CheatCase::OPEN)->where('score', '>=', (int) config('game.watch.limit'))->count();
    }

    public static function level($score)
    {
        return match (true) {
            $score >= static::STRONG => 'strong',
            $score >= (int) config('game.watch.limit') => 'suspicious',
            $score >= static::WATCHED => 'watched',
            default => 'low',
        };
    }

    /**
     * The team has decided.
     *
     * @param string $action one of the moderation, dismiss is an innocent player
     */
    public function decide(CheatCase $case, User $member, $action, $note = null)
    {
        $user = $case->user;

        abort_if($user->isAdmin() || $user->is($member), 403);

        DB::transaction(function () use ($case, $member, $action, $note, $user) {
            $values = ['decided_at' => Carbon::now(), 'decided_by' => $member->id, 'note' => $note, 'action' => $action];

            if ($action === 'watch') {
                $case->update($values + ['status' => CheatCase::WATCHED]);
            } else {
                $case->update($values + ['status' => $action === 'dismiss' ? CheatCase::CLEAN : CheatCase::PUNISHED, 'score' => 0]);
                CheatSignal::where('user_id', $user->id)->whereNull('closed_at')->update(['closed_at' => Carbon::now()]);
            }

            $reason = $note ?: trans('messages.watch.reason');

            if ($action === 'warn') {
                $message = Message::create(['recipient_id' => $user->id, 'message' => trans('messages.report.message.warning', ['reason' => $reason])]);
                $user->notify(new MessageSended($message->id));
            } elseif ((ModerationManager::ACTIONS[$action] ?? null) !== null) {
                app(ModerationManager::class)->ban($user, ModerationManager::ACTIONS[$action], $reason);
            }

            TeamLog::write($member, 'watch', "{$user->username}: {$action}");
        });
    }
}
