<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\Message;
use App\Models\Planet;
use App\Models\Territory;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The starmap is divided into squares. The alliance with the most planets in a
 * square owns it, and its planets there work a little better.
 */
class TerritoryManager
{
    /**
     * The length of a side on the starmap.
     */
    const SIZE = 4096;

    const CAPITAL_POINTS = 2;

    /**
     * The colors which look good on the dark starmap.
     */
    const COLORS = [
        '#35c6ff', '#ffb03c', '#ff5fb0', '#58e68b', '#b48bff', '#ff6a5c',
        '#ffe15c', '#4dffd8', '#5c8bff', '#ff9a7a', '#c9f45c', '#e8ecf5',
    ];

    const RANKING_COUNT = 10;

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return (bool) config('game.territory.is_enabled');
    }

    /**
     * Get the name of a square, for example "C-7".
     *
     * @return string
     */
    public static function name($x, $y)
    {
        $letters = $x < 26 ? '' : chr(64 + intdiv($x, 26));

        return $letters.chr(65 + $x % 26).'-'.($y + 1);
    }

    /**
     * @return string
     */
    public static function color(Alliance $alliance)
    {
        return static::COLORS[$alliance->color ?? $alliance->id % count(static::COLORS)] ?? static::COLORS[0];
    }

    /**
     * Count the planets again. A square only changes its owner if another
     * alliance has more points.
     */
    public function run()
    {
        // Two cronjobs at the same time would write everything twice.
        Cache::lock('territories', 120)->get(function () {
            $planets = Planet::toBase()
                ->join('users', 'users.id', '=', 'planets.user_id')
                ->get(['planets.id', 'planets.x', 'planets.y', 'planets.territory_bonus', 'users.alliance_id', 'users.capital_id', 'users.is_enabled']);

            $owners = static::isEnabled() ? $this->update($planets) : [];

            if (! static::isEnabled()) {
                Territory::query()->delete();
            }

            $this->syncPlanets($planets, $owners);
        });
    }

    /**
     * Add the bonus to the values of a planet.
     *
     * @return array
     */
    public function apply(Planet $planet, array $attributes)
    {
        if ($planet->user_id && $planet->territory_bonus) {
            foreach (['mining_rate', 'production_rate'] as $name) {
                if (! empty($attributes[$name])) {
                    $attributes[$name] = (int) round($attributes[$name] * (1 + $planet->territory_bonus / 100));
                }
            }
        }

        return $attributes;
    }

    /**
     * Get everything for the starmap and the page.
     *
     * @return array
     */
    public function state(User $user)
    {
        $territories = Territory::with('alliance')->orderByDesc('points')->orderBy('id')->get();
        $alliances = $territories->pluck('alliance')->when($user->alliance, fn ($items) => $items->push($user->alliance))->unique('id');
        $counts = $territories->countBy('alliance_id');
        $planets = $this->planets($territories);

        return [
            'size' => static::SIZE,
            'bonus' => (int) config('game.territory.bonus'),
            'minimum' => (int) config('game.territory.minimum'),
            'alliance_id' => $user->alliance_id,
            'territories' => $territories->map(fn (Territory $territory) => [
                'x' => $territory->x,
                'y' => $territory->y,
                'name' => $territory->name,
                'alliance_id' => $territory->alliance_id,
                'points' => $territory->points,
                'planets' => $planets["{$territory->x}-{$territory->y}"] ?? [],
            ])->all(),
            'alliances' => $alliances->mapWithKeys(fn (Alliance $alliance) => [$alliance->id => $this->alliance($alliance)])->all() ?: null,
            'ranking' => $counts->sortDesc()->take(static::RANKING_COUNT)->map(fn ($count, $id) => ['alliance_id' => $id, 'count' => $count])->values()->all(),
            'home' => $user->capital ? ['x' => intdiv($user->capital->x, static::SIZE), 'y' => intdiv($user->capital->y, static::SIZE)] : null,
            'colors' => static::COLORS,
            'can_choose' => $user->alliance && (int) $user->alliance_role === Alliance::ROLE_LEADER,
        ];
    }

    /**
     * Get the positions of the planets which belong to the owner of their square. The
     * border on the starmap wraps around them.
     *
     * @return array
     */
    protected function planets(Collection $territories)
    {
        $owners = $territories->mapWithKeys(fn (Territory $territory) => ["{$territory->x}-{$territory->y}" => $territory->alliance_id]);

        return Planet::toBase()
            ->join('users', 'users.id', '=', 'planets.user_id')
            ->whereIn('users.alliance_id', $owners->unique()->values())
            ->orderBy('planets.id')
            ->get(['planets.x', 'planets.y', 'users.alliance_id'])
            ->filter(fn ($planet) => ($owners[$this->key($planet)] ?? null) == $planet->alliance_id)
            ->groupBy(fn ($planet) => $this->key($planet))
            ->map(fn ($items) => $items->map(fn ($planet) => [(int) $planet->x, (int) $planet->y])->all())
            ->all();
    }

    /**
     * Get the points of all alliances in a square.
     *
     * @return array
     */
    public function show(User $user, $x, $y)
    {
        abort_if(max($x, $y) >= Generator::SIZE / static::SIZE, 404);

        $planets = Planet::toBase()
            ->join('users', 'users.id', '=', 'planets.user_id')
            ->where('planets.x', '>=', $x * static::SIZE)->where('planets.x', '<', ($x + 1) * static::SIZE)
            ->where('planets.y', '>=', $y * static::SIZE)->where('planets.y', '<', ($y + 1) * static::SIZE)
            ->get(['planets.id', 'planets.x', 'planets.y', 'users.id as user_id', 'users.alliance_id', 'users.capital_id', 'users.is_enabled']);

        $points = $this->points($planets)["{$x}-{$y}"] ?? [];
        $alliances = Alliance::whereKey(array_keys($points))->get()->keyBy('id');

        arsort($points);

        return [
            'x' => (int) $x,
            'y' => (int) $y,
            'name' => static::name($x, $y),
            'owner_id' => Territory::where(['x' => $x, 'y' => $y])->value('alliance_id'),
            'own_planet_count' => $planets->where('user_id', $user->id)->count(),
            'center' => [(int) (($x + .5) * static::SIZE), (int) (($y + .5) * static::SIZE)],
            'points' => array_map(
                fn ($id) => $this->alliance($alliances[$id]) + ['points' => $points[$id]], array_slice(array_keys($points), 0, static::RANKING_COUNT)
            ),
        ];
    }

    /**
     * The leader chooses the color of the alliance.
     */
    public function choose(User $user, $color)
    {
        if (! $user->alliance || (int) $user->alliance_role !== Alliance::ROLE_LEADER) {
            throw new HttpException(400);
        }

        $user->alliance->update(['color' => $color]);
    }

    /**
     * Find the owners and tell the alliances who fight about a square.
     *
     * @return array the ids of the alliances by the square
     */
    protected function update(Collection $planets)
    {
        $territories = Territory::all()->keyBy(fn (Territory $territory) => "{$territory->x}-{$territory->y}");
        $minimum = max(1, (int) config('game.territory.minimum'));
        $owners = [];
        $changes = [];

        foreach ($this->points($planets) as $key => $points) {
            $best = max($points);
            $old = $territories->get($key);

            if ($best < $minimum) {
                continue;
            }

            // With the same points the old owner stays, and nobody gets an empty square with a draw.
            $leaders = array_keys($points, $best, true);
            $owner = $old && in_array($old->alliance_id, $leaders, true) ? $old->alliance_id : (count($leaders) === 1 ? $leaders[0] : null);

            if (! $owner) {
                continue;
            }

            $owners[$key] = $owner;
            [$x, $y] = array_map('intval', explode('-', $key));

            if (! $old) {
                Territory::create(['x' => $x, 'y' => $y, 'alliance_id' => $owner, 'points' => $best, 'taken_at' => Carbon::now()]);
            } elseif ($old->alliance_id !== $owner) {
                $changes[] = [static::name($x, $y), $owner, $old->alliance_id];
                $old->update(['alliance_id' => $owner, 'points' => $best, 'taken_at' => Carbon::now()]);
            } elseif ($old->points !== $best) {
                $old->update(['points' => $best]);
            }
        }

        Territory::whereKey($territories->diffKeys($owners)->pluck('id'))->delete();

        $this->tell($changes);

        return $owners;
    }

    /**
     * Get the points of the alliances by the square.
     *
     * @return array
     */
    protected function points(Collection $planets)
    {
        $points = [];

        foreach ($planets as $planet) {
            if (! $planet->alliance_id || ! $planet->is_enabled) {
                continue;
            }

            $key = $this->key($planet);
            $points[$key][$planet->alliance_id] = ($points[$key][$planet->alliance_id] ?? 0)
                + ($planet->capital_id == $planet->id ? static::CAPITAL_POINTS : 1);
        }

        return $points;
    }

    /**
     * Only the planets with another bonus have to be calculated again.
     */
    protected function syncPlanets(Collection $planets, array $owners)
    {
        $bonus = max(0, (int) config('game.territory.bonus'));
        $changed = [];

        foreach ($planets as $planet) {
            $value = $planet->alliance_id && ($owners[$this->key($planet)] ?? null) === (int) $planet->alliance_id ? $bonus : 0;

            if ($value !== (int) $planet->territory_bonus) {
                $changed[$planet->id] = $value;
            }
        }

        foreach (array_chunk($changed, 200, true) as $values) {
            Planet::with('user')->whereKey(array_keys($values))->get()->each(function (Planet $planet) use ($values) {
                $planet->update(['territory_bonus' => $values[$planet->id]]);

                app(StateManager::class)->syncPlanet($planet);
                event(new UserUpdated($planet->user_id));
            });
        }
    }

    /**
     * One message is enough, even if there are several squares.
     */
    protected function tell(array $changes)
    {
        $alliances = Alliance::whereKey(array_merge(array_column($changes, 1), array_column($changes, 2)))->get()->keyBy('id');
        $lines = [];

        foreach ($changes as [$name, $winner, $loser]) {
            if (! isset($alliances[$winner], $alliances[$loser])) {
                continue;
            }

            $values = ['name' => $name, 'winner' => $alliances[$winner]->name, 'loser' => $alliances[$loser]->name];
            $lines[$winner][] = trans('messages.territory.message.won', $values);
            $lines[$loser][] = trans('messages.territory.message.lost', $values);

            app(NewsManager::class)->write('territory', 'banner-territory', $values);
        }

        foreach ($lines as $id => $texts) {
            $alliances[$id]->members()->where('is_bot', false)->get()->each(function (User $user) use ($texts) {
                $message = Message::create(['recipient_id' => $user->id, 'message' => implode("\n", $texts)]);

                $user->notify(new MessageSended($message->id, false));
            });
        }
    }

    protected function alliance(Alliance $alliance)
    {
        return [
            'id' => $alliance->id,
            'name' => $alliance->name,
            'tag' => $alliance->tag,
            'logo' => $alliance->logo(),
            'color' => static::color($alliance),
        ];
    }

    protected function key($planet)
    {
        return intdiv($planet->x, static::SIZE).'-'.intdiv($planet->y, static::SIZE);
    }
}
