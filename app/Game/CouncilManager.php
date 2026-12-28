<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\CouncilSession;
use App\Models\CouncilVote;
use App\Models\Message;
use App\Models\Planet;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The alliances vote for a law which works for the whole galaxy.
 */
class CouncilManager
{
    const TRADE = 'trade';
    const FLIGHT = 'flight';
    const BUILD = 'build';
    const TRAINING = 'training';
    const DEFENSE = 'defense';
    const SALVAGE = 'salvage';
    const HUNT = 'hunt';
    const MINING = 'mining';
    const TAX = 'tax';
    const TRUCE = 'truce';

    /**
     * The laws with their value in percent.
     */
    const LAWS = [
        self::TRADE => 100,
        self::FLIGHT => 20,
        self::BUILD => 15,
        self::TRAINING => 15,
        self::DEFENSE => 20,
        self::SALVAGE => 100,
        self::HUNT => 25,
        self::MINING => 100,
        self::TAX => 10,
        self::TRUCE => 0,
    ];

    /**
     * How many laws can be chosen?
     */
    const OPTION_COUNT = 3;

    /**
     * The votes of the strongest alliances, all others have one.
     */
    const WEIGHTS = [3, 2];

    /**
     * The current session, false if it is not loaded.
     *
     * @var CouncilSession|false|null
     */
    protected $session = false;

    /**
     * The sessions by law.
     *
     * @var array
     */
    protected $periods = [];

    /**
     * Only who has played in the last days gets a share of the tax.
     */
    const ACTIVE_DAYS = 14;

    /**
     * Load the session again.
     */
    public function forget()
    {
        $this->session = false;
        $this->periods = [];
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.council.is_enabled');
    }

    /**
     * Get the last session.
     *
     * @return CouncilSession|null
     */
    public function session()
    {
        if ($this->session === false) {
            $this->session = CouncilSession::orderByDesc('id')->first();
        }

        return $this->session;
    }

    /**
     * Get the value of the law, for example 0.2. It is 0 if the law does not work.
     *
     * @return float
     */
    public function bonus($law)
    {
        return $this->isLaw($law) ? static::LAWS[$law] / 100 : 0;
    }

    /**
     * Is the law in force?
     *
     * @return bool
     */
    public function isLaw($law)
    {
        $session = $this->isEnabled() ? $this->session() : null;

        return $session?->law === $law && $session->isActive();
    }

    /**
     * Get the seconds since the time in which the law was in force.
     *
     * @return int
     */
    public function seconds($law, Carbon $from)
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        $this->periods[$law] ??= CouncilSession::where('law', $law)->whereNotNull('counted_at')->get(['counted_at', 'ended_at']);
        $now = Carbon::now()->timestamp;

        return $this->periods[$law]->sum(fn (CouncilSession $session) => max(
            0, min($now, $session->ended_at->timestamp) - max($from->timestamp, $session->counted_at->timestamp)
        ));
    }

    /**
     * Is the position in the core of the galaxy while the truce is in force?
     *
     * @return bool
     */
    public function isTruce($x, $y)
    {
        return $this->isLaw(static::TRUCE) && hypot($x - $this->center(), $y - $this->center()) <= $this->coreRadius();
    }

    /**
     * @return int
     */
    public function center()
    {
        return intdiv(Generator::SIZE, 2);
    }

    /**
     * @return float
     */
    public function coreRadius()
    {
        return config('game.council.core_radius') * config('starmap.scale');
    }

    /**
     * Collect the tax of the trade until the law ends.
     */
    public function collect(int $energy)
    {
        if ($energy > 0 && $this->isLaw(static::TAX)) {
            CouncilSession::whereKey($this->session()->id)->toBase()->increment('pot', $energy);
        }
    }

    /**
     * Everybody gets the same share of the collected tax.
     */
    protected function share()
    {
        $session = CouncilSession::where('pot', '>', 0)->where('ended_at', '<=', Carbon::now())->orderBy('id')->first();

        if (! $session) {
            return;
        }

        DB::transaction(function () use ($session) {
            $session = CouncilSession::whereKey($session->id)->lockForUpdate()->first();
            $users = User::where('is_bot', false)->where('is_enabled', true)->whereNotNull('started_at')
                ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS))->orderBy('id')->lockForUpdate()->get();
            $energy = $users->isEmpty() ? 0 : intdiv((int) $session->pot, $users->count());

            foreach ($energy ? $users : [] as $user) {
                $user->incrementEnergy($energy);

                $message = Message::create(['recipient_id' => $user->id, 'message' => trans('messages.council.message_tax', [
                    'energy' => number_format($energy, 0, ',', app()->getLocale() === 'de' ? '.' : ','),
                ])]);
                $user->notify(new MessageSended($message->id, false));
                event(new UserUpdated($user->id));
            }

            $session->update(['pot' => 0]);
        });
    }

    /**
     * Get the law for the events of the galaxy.
     *
     * @return array|null
     */
    public function event()
    {
        $session = $this->isEnabled() ? $this->session() : null;

        return $session?->isActive() ? [
            'id' => "law-{$session->id}",
            'image' => NewsManager::image("law-{$session->law}"),
            'icon' => 'fa-gavel',
            'is_running' => true,
            'starts_at' => $session->counted_at->toDateTimeString(),
            'ended_at' => $session->ended_at->toDateTimeString(),
        ] + $this->law($session->law) : null;
    }

    /**
     * Get everything for the page.
     *
     * @return array
     */
    public function state(User $user)
    {
        $session = $this->isEnabled() ? $this->session() : null;
        $weights = $this->weights();
        $isOpen = $session && ($session->isVoting() || $session->isActive());
        $votes = $isOpen ? $session->votes()->with('alliance')->orderBy('id')->get() : collect();
        $weight = $weights->get($user->alliance_id, 0);

        return [
            'is_enabled' => $this->isEnabled(),
            'min_members' => (int) config('game.council.min_members'),
            'weight' => $weight,
            'is_voting' => $isOpen && $session->isVoting(),
            'can_vote' => $isOpen && $session->isVoting() && $weight > 0 && $user->alliance_role >= Alliance::ROLE_OFFICER,
            'ended_at' => $isOpen
                ? ($session->isVoting() ? $session->voting_ended_at : $session->ended_at)->toDateTimeString()
                : null,
            'law' => $isOpen && $session->isActive() ? $session->law : null,
            'laws' => $isOpen ? array_map(fn ($law) => $this->law($law) + [
                'key' => $law,
                'image' => NewsManager::image("law-{$law}"),
                'is_own' => $votes->contains(fn (CouncilVote $vote) => $vote->law === $law && $vote->alliance_id == $user->alliance_id),
                'votes' => $votes->where('law', $law)->sum(fn (CouncilVote $vote) => $weights->get($vote->alliance_id, 0)),
                'alliances' => $votes->where('law', $law)->map(fn (CouncilVote $vote) => $vote->alliance->tag)->values(),
            ], $session->laws) : [],
        ];
    }

    /**
     * Vote for the alliance. The vote can be changed until the end.
     */
    public function vote(User $user, $law)
    {
        DB::transaction(function () use ($user, $law) {
            $session = CouncilSession::orderByDesc('id')->lockForUpdate()->first();
            $user = $user->fresh();

            if (! $this->isEnabled()
                || ! $session?->isVoting()
                || ! in_array($law, $session->laws, true)
                || $user->alliance_role < Alliance::ROLE_OFFICER
                || ! $this->weights()->has($user->alliance_id)) {
                throw ValidationException::withMessages(['alliance' => trans('messages.council.closed')]);
            }

            $vote = $session->votes()->firstOrNew(['alliance_id' => $user->alliance_id]);
            $isNew = $vote->law !== $law;

            $vote->fill(['law' => $law, 'user_id' => $user->id])->save();

            if ($isNew) {
                $this->log($user->alliance, 'council_voted', $this->law($law)['name']);
            }
        });
    }

    /**
     * Count the votes and start the next session.
     */
    public function run()
    {
        // Two cronjobs at the same time must not create two sessions.
        Cache::lock('galactic-council', 60)->get(function () {
            $this->forget();

            if (! $this->isEnabled()) {
                return;
            }

            $this->share();
            $session = $this->session();

            // The mines are slower again.
            if ($session?->law === static::MINING && $session->ended_at <= Carbon::now() && Cache::get('council-synced') !== $session->id) {
                $this->sync();
                Cache::forever('council-synced', $session->id);
            }

            if ($session && ! $session->counted_at && ! $session->isVoting()) {
                $this->count($session);
            }

            if (! $session || $session->ended_at <= Carbon::now()) {
                $this->open($session);
            }
        });
    }

    /**
     * Get the name and the description of the law.
     *
     * @return array
     */
    public function law($law)
    {
        return [
            'name' => trans("messages.council.laws.{$law}.name"),
            'description' => trans("messages.council.laws.{$law}.description", ['value' => static::LAWS[$law]]),
        ];
    }

    /**
     * Get the number of votes of each alliance in the council.
     *
     * @return Collection
     */
    public function weights()
    {
        return Alliance::query()
            ->has('members', '>=', max(1, (int) config('game.council.min_members')))
            ->withSum('members', 'experience')
            ->orderByDesc('members_sum_experience')
            ->orderBy('id')
            ->get(['id'])
            ->values()
            ->mapWithKeys(fn (Alliance $alliance, $index) => [$alliance->id => static::WEIGHTS[$index] ?? 1]);
    }

    protected function open(?CouncilSession $last)
    {
        $weights = $this->weights();

        // Nobody could vote.
        if ($weights->isEmpty()) {
            return;
        }

        $laws = collect(array_keys(static::LAWS))->reject(fn ($law) => $law === $last?->law)->shuffle()->take(static::OPTION_COUNT);
        $voting = Carbon::now()->addSeconds(config('game.council.voting_time'));

        CouncilSession::create([
            'laws' => $laws->values()->all(),
            'voting_ended_at' => $voting,
            'ended_at' => $voting->copy()->addSeconds(config('game.council.law_time')),
        ]);

        foreach (Alliance::whereKey($weights->keys())->get() as $alliance) {
            $this->log($alliance, 'council_opened', $laws->map(fn ($law) => $this->law($law)['name'])->implode(', '));
        }
    }

    protected function count(CouncilSession $session)
    {
        $weights = $this->weights();

        // With the same number of votes the law with the first vote wins.
        $law = $session->votes()->orderBy('id')->get()
            ->filter(fn (CouncilVote $vote) => $weights->has($vote->alliance_id))
            ->groupBy('law')
            ->map(fn ($votes) => $votes->sum(fn (CouncilVote $vote) => $weights[$vote->alliance_id]))
            ->sortDesc()
            ->keys()
            ->first();

        // Without a law the next session starts at once.
        $session->update(['law' => $law, 'counted_at' => Carbon::now()] + ($law ? [] : ['ended_at' => Carbon::now()]));

        if (! $law) {
            return;
        }

        foreach (Alliance::whereKey($weights->keys())->get() as $alliance) {
            $this->log($alliance, 'council_decided', $this->law($law)['name']);
        }

        app(NewsManager::class)->law($session);

        $this->sync();
    }

    /**
     * Tell the open pages that the values have changed.
     */
    protected function sync()
    {
        User::whereNotNull('started_at')->toBase()->increment('sync_version');
        Planet::whereNotNull('user_id')->toBase()->increment('sync_version');
    }

    protected function log(Alliance $alliance, $event, $message)
    {
        $alliance->messages()->create(['event' => $event, 'message' => $message]);

        foreach ($alliance->members()->where('is_bot', false)->pluck('id') as $id) {
            event(new UserUpdated($id));
        }
    }
}
