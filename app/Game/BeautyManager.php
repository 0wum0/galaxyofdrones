<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Planet;
use App\Models\PlanetAward;
use App\Models\PlanetHeart;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Visitors give hearts to the planets of other players. Every week the most
 * beautiful planets win a prize. It belongs to the main game.
 */
class BeautyManager
{
    /**
     * The solarion of the places.
     */
    const PRIZES = [1 => 10, 2 => 6, 3 => 3];

    const PAGE_SIZE = 10;

    const OWN_COUNT = 5;

    const DISCOVER_COUNT = 6;

    const HISTORY_COUNT = 5;

    /**
     * Only planets of players who were here in these days are proposed.
     */
    const ACTIVE_DAYS = 30;

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.beauty.is_enabled') && VisitManager::isEnabled() && ! Universe::isSeason();
    }

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $this->check();

        $given = $this->given($user);
        $ranking = $this->ranking($this->week());
        $planets = $this->planets($ranking->pluck('planet_id'));

        return [
            'ended_at' => $this->monday()->addWeek()->utc()->toDateTimeString(),
            'limit' => $this->limit(),
            'left' => max(0, $this->limit() - $given->count()),
            'prizes' => array_map(fn ($place) => ['place' => $place, 'solarion' => $this->prize($place)], array_keys(static::PRIZES)),
            'planets' => $ranking->take(static::PAGE_SIZE)
                ->map(fn ($row, $i) => $this->item($planets[$row->planet_id], $user, $given) + ['place' => $i + 1, 'hearts' => (int) $row->hearts])
                ->values()->all(),
            'own' => $this->own($user, $ranking),
            'discover' => $this->discover($user, $given),
            'history' => $this->history(),
        ];
    }

    /**
     * Get the hearts of a planet for its visitor.
     *
     * @return array|null
     */
    public function heart(User $user, Planet $planet)
    {
        if (! static::isEnabled() || ! $planet->user_id || $planet->user->is_bot) {
            return null;
        }

        $given = $this->given($user);

        return [
            'count' => $this->hearts($this->week())->where('planet_hearts.planet_id', $planet->id)->count(),
            'is_given' => $given->contains($planet->id),
            'is_own' => $planet->user_id == $user->id,
            'left' => max(0, $this->limit() - $given->count()),
            'title' => $this->title($planet),
        ];
    }

    /**
     * Give a heart or take it back.
     */
    public function toggle(User $user, Planet $planet)
    {
        $this->check();

        if (! $planet->user_id || $planet->user->is_bot) {
            $this->fail('gone');
        }

        if ($planet->user_id == $user->id) {
            $this->fail('own_planet');
        }

        // Nobody can win with a second account.
        if (app(WatchManager::class)->isLinked($user->id, $planet->user_id)) {
            $this->fail('linked');
        }

        DB::transaction(function () use ($user, $planet) {
            // The lock prevents that somebody gives too many hearts.
            User::whereKey($user->id)->lockForUpdate()->first();

            $keys = ['week' => $this->week(), 'planet_id' => $planet->id, 'user_id' => $user->id];

            if (PlanetHeart::where($keys)->delete()) {
                return;
            }

            if ($this->given($user)->count() >= $this->limit()) {
                $this->fail('limit');
            }

            PlanetHeart::create($keys + ['owner_id' => $planet->user_id]);
            app(AwayManager::class)->log($planet->user, 'heart', trans('messages.beauty.away', ['planet' => $planet->display_name]));
        });
    }

    /**
     * Give the prizes of the weeks which are over.
     */
    public function run()
    {
        if (Universe::isSeason()) {
            return;
        }

        // Two cronjobs at the same time must not pay twice.
        Cache::lock('planet-hearts', 60)->get(fn () => PlanetHeart::where('is_counted', false)
            ->where('week', '<', $this->week())
            ->distinct()->orderBy('week')->pluck('week')
            ->each(fn ($week) => $this->finish($week)));
    }

    protected function finish($week)
    {
        $winners = DB::transaction(function () use ($week) {
            $winners = config('game.beauty.is_enabled') ? $this->ranking($week)->take(count(static::PRIZES)) : collect();

            // A second call must not pay again.
            if (! PlanetHeart::where('week', $week)->where('is_counted', false)->update(['is_counted' => true])) {
                return collect();
            }

            $planets = $this->planets($winners->pluck('planet_id'));

            return $winners->map(function ($row, $i) use ($week, $planets) {
                $planet = $planets[$row->planet_id];
                $user = User::whereKey($planet->user_id)->lockForUpdate()->first();
                $user->update(['solarion' => $user->solarion + $this->prize($i + 1)]);

                return PlanetAward::create([
                    'week' => $week,
                    'place' => $i + 1,
                    'planet_id' => $planet->id,
                    'user_id' => $user->id,
                    'name' => $planet->display_name,
                    'hearts' => $row->hearts,
                ])->setRelation('user', $user)->setRelation('planet', $planet);
            });
        });

        $winners->each(fn (PlanetAward $award) => $this->congratulate($award));

        if ($winner = $winners->first()) {
            app(NewsManager::class)->beauty($winner);
        }
    }

    protected function congratulate(PlanetAward $award)
    {
        $text = trans('messages.beauty.message', [
            'planet' => $award->name,
            'place' => $award->place,
            'count' => $award->hearts,
            'solarion' => $this->prize($award->place),
        ]);

        $message = Message::create(['recipient_id' => $award->user_id, 'message' => $text]);
        $award->user->notify(new MessageSended($message->id, false));

        app(CelebrationManager::class)->beauty($award->user, $award->place, $award->name);
        event(new UserUpdated($award->user_id));
    }

    /**
     * Get the best planets, the best first. Every player can only win with one.
     *
     * @return Collection
     */
    protected function ranking($week)
    {
        return $this->hearts($week)->toBase()
            ->select('planet_hearts.planet_id', 'planet_hearts.owner_id')
            ->selectRaw('count(*) as hearts, max(planet_hearts.id) as last_id')
            ->groupBy('planet_hearts.planet_id', 'planet_hearts.owner_id')
            ->orderByDesc('hearts')
            // Who had them first is better.
            ->orderBy('last_id')
            ->get()
            ->unique('owner_id')
            ->values();
    }

    /**
     * Get the hearts which count. Banned players can neither give them nor win.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function hearts($week)
    {
        return PlanetHeart::where('week', $week)
            ->whereHas('planet', fn ($query) => $query->whereColumn('planets.user_id', 'planet_hearts.owner_id'))
            ->whereHas('owner', fn ($query) => $query->where('is_enabled', true)->where('is_bot', false))
            ->whereHas('user', fn ($query) => $query->where('is_enabled', true));
    }

    /**
     * Get the planets which got a heart of the user in this week.
     *
     * @return Collection
     */
    protected function given(User $user)
    {
        return PlanetHeart::where('week', $this->week())->where('user_id', $user->id)->pluck('planet_id');
    }

    /**
     * @return Collection
     */
    protected function planets($ids)
    {
        return Planet::with('user.alliance')->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * @return array
     */
    protected function item(Planet $planet, User $user, Collection $given)
    {
        return [
            'id' => $planet->id,
            'name' => $planet->display_name,
            'resource_id' => $planet->resource_id,
            'decor' => DecorManager::of($planet),
            'username' => $planet->user->username,
            'alliance' => $planet->user->alliance?->tag,
            'is_own' => $planet->user_id == $user->id,
            'is_given' => $given->contains($planet->id),
        ];
    }

    /**
     * Get the own planets with the most hearts.
     *
     * @return array
     */
    protected function own(User $user, Collection $ranking)
    {
        $counts = $this->hearts($this->week())->where('planet_hearts.owner_id', $user->id)->toBase()
            ->select('planet_hearts.planet_id')->selectRaw('count(*) as hearts')
            ->groupBy('planet_hearts.planet_id')
            ->orderByDesc('hearts')
            ->limit(static::OWN_COUNT)
            ->get();
        $planets = $this->planets($counts->pluck('planet_id'));
        $place = $ranking->search(fn ($row) => $row->owner_id == $user->id);

        return [
            'place' => $place === false ? null : $place + 1,
            'planets' => $counts->map(fn ($row) => [
                'id' => $row->planet_id,
                'name' => $planets[$row->planet_id]->display_name,
                'hearts' => (int) $row->hearts,
            ])->all(),
        ];
    }

    /**
     * Propose planets which are worth a visit.
     *
     * @return array
     */
    protected function discover(User $user, Collection $given)
    {
        return Planet::with('user.alliance')
            ->whereNotIn('id', $given)
            ->where('user_id', '!=', $user->id)
            ->whereHas('user', fn ($query) => $query
                ->where('is_bot', false)
                ->where('is_enabled', true)
                ->whereNotNull('started_at')
                ->whereColumn('capital_id', 'planets.id')
                ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS)))
            ->inRandomOrder()
            ->limit(static::DISCOVER_COUNT)
            ->get()
            ->map(fn (Planet $planet) => $this->item($planet, $user, $given))
            ->all();
    }

    /**
     * Get the winners of the last weeks.
     *
     * @return array
     */
    protected function history()
    {
        $weeks = PlanetAward::distinct()->orderByDesc('week')->limit(static::HISTORY_COUNT)->pluck('week');

        return PlanetAward::with('user', 'planet')->whereIn('week', $weeks)->orderByDesc('week')->orderBy('place')->get()
            ->groupBy('week')
            ->map(fn ($awards, $week) => [
                'day' => Carbon::parse($week)->addDays(6)->format('d.m.Y'),
                'planets' => $awards->map(fn (PlanetAward $award) => [
                    'id' => $award->planet_id,
                    'place' => $award->place,
                    'name' => $award->name,
                    'username' => $award->user->username,
                    'hearts' => $award->hearts,
                    // Somebody else may own it now.
                    'can_visit' => (bool) $award->planet->user_id,
                ])->all(),
            ])->values()->all();
    }

    /**
     * Get the place of the last week, the title stays for one week.
     *
     * @return int|null
     */
    protected function title(Planet $planet)
    {
        return PlanetAward::where('week', $this->monday()->subWeek()->toDateString())
            ->where('planet_id', $planet->id)
            ->where('user_id', $planet->user_id)
            ->value('place');
    }

    /**
     * @return Carbon
     */
    protected function monday()
    {
        return Carbon::now(config('game.admin_timezone'))->startOfWeek(Carbon::MONDAY);
    }

    /**
     * @return string
     */
    protected function week()
    {
        return $this->monday()->toDateString();
    }

    protected function limit()
    {
        return (int) config('game.beauty.hearts');
    }

    protected function prize($place)
    {
        return (int) round(static::PRIZES[$place] * config('game.beauty.reward_factor'));
    }

    protected function check()
    {
        abort_unless(static::isEnabled(), 404);
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['heart' => trans("messages.beauty.{$message}", ['count' => $this->limit()])]);
    }
}
