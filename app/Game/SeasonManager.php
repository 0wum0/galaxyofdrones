<?php

namespace App\Game;

use App\Contracts\Starmap\Generator;
use App\Contracts\Starmap\Renderer;
use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Season;
use App\Models\SeasonResult;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator as Starmap;
use App\Support\Language;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The seasons: fast rounds in an own galaxy. Who holds the planet with the
 * artifact long enough wins. All methods are called in the main game.
 */
class SeasonManager
{
    /**
     * The name of the planet with the artifact.
     */
    const ARTIFACT_NAME = 'Arkanon';

    /**
     * The energy and the solarion of the places, zero is for all others.
     */
    const REWARDS = [
        1 => [50000, 10],
        2 => [30000, 6],
        3 => [20000, 4],
        0 => [5000, 1],
    ];

    /**
     * Who has not really played does not get anything.
     */
    const MIN_LEVEL = 2;

    const ACTIVE_DAYS = 30;

    /**
     * What the player keeps in both galaxies.
     */
    const ACCOUNT = [
        'username', 'email', 'password', 'remember_token', 'is_enabled', 'email_verified_at',
        'is_notification_enabled', 'discord_webhook', 'discord_types', 'avatar', 'is_online_visible', 'skins', 'locale',
    ];

    /**
     * The tables with the content of the game.
     */
    const CONTENT = ['settings', 'resources', 'buildings', 'units'];

    /**
     * Do everything that is due.
     */
    public function run()
    {
        Cache::lock('seasons', 1800)->get(function () {
            $this->plan();

            Season::whereIn('state', [Season::STATE_PLANNED, Season::STATE_BUILDING])
                ->where('starts_at', '<=', Carbon::now())
                ->orderBy('id')
                ->limit(Season::running() ? 0 : 1)
                ->get()
                ->each(fn (Season $season) => $this->build($season));

            $season = Season::running();

            if (! $season) {
                return;
            }

            $this->syncAccounts($season);
            $this->placeArtifact($season);
            $this->checkHolder($season);

            if ($season->ended_at->isPast() || $season->winsAt()?->isPast()) {
                $this->finish($season);
            }
        });
    }

    /**
     * Plan the next season.
     */
    protected function plan()
    {
        if (! config('game.season.is_enabled') || Season::where('state', '!=', Season::STATE_FINISHED)->exists()) {
            return;
        }

        $last = Season::orderByDesc('ended_at')->first();

        $this->create($last ? $last->ended_at->copy()->addSeconds(config('game.season.pause'))->max(Carbon::now()) : Carbon::now());
    }

    /**
     * Create a season with the current settings.
     *
     * @return Season
     */
    public function create(Carbon $startsAt)
    {
        return Season::create($this->defaults($startsAt));
    }

    /**
     * @return array
     */
    public function defaults(Carbon $startsAt)
    {
        $duration = config('game.season.duration');

        return [
            'number' => Season::max('number') + 1,
            'speed' => config('game.season.speed'),
            'size' => config('game.season.size'),
            'bot_count' => config('game.season.bot_count'),
            'hold_time' => config('game.season.hold_time'),
            'starts_at' => $startsAt,
            'artifact_at' => $startsAt->copy()->addSeconds((int) ($duration * config('game.season.artifact_after') / 100)),
            'ended_at' => $startsAt->copy()->addSeconds($duration),
        ];
    }

    /**
     * Create the galaxy. It starts again from the beginning if it was stopped.
     */
    protected function build(Season $season)
    {
        $season->update(['state' => Season::STATE_BUILDING]);

        $this->dropTables();

        $content = [];

        foreach (static::CONTENT as $table) {
            $content[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        Universe::inSeason($season, function () use ($season, $content) {
            Cache::flush();

            Artisan::call('migrate', ['--force' => true]);

            Schema::withoutForeignKeyConstraints(function () use ($content) {
                foreach ($content as $table => $rows) {
                    DB::table($table)->delete();

                    foreach (array_chunk($rows, 100) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });

            app(Generator::class)->generate();
            app(Renderer::class)->clear();

            for ($i = 0; $i < $season->bot_count; ++$i) {
                app(BotManager::class)->create(mt_rand(1, 3), mt_rand(1, 3));
            }

            Artisan::call('rank:update');
        });

        $season->update(['state' => Season::STATE_RUNNING]);

        app(NewsManager::class)->write('season_start', 'banner-season', ['number' => $season->number]);

        $this->announce('start', [
            'number' => $season->number, 'speed' => $season->speed, 'time' => $this->time($season->ended_at),
        ]);
    }

    /**
     * Delete the galaxy of the last season. Nothing else has this prefix.
     */
    protected function dropTables()
    {
        $tables = array_filter(
            array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name'),
            fn ($name) => str_starts_with($name, Universe::PREFIX)
        );

        Schema::withoutForeignKeyConstraints(fn () => array_map(fn ($name) => Schema::drop($name), $tables));
    }

    /**
     * Join the running season or come back to it.
     */
    public function join(User $user)
    {
        $season = Season::running() ?: $this->fail('closed');
        $account = $this->account($user->id);
        $friendId = app(ReferralManager::class)->inviterId($user);

        Universe::inSeason($season, fn () => DB::transaction(function () use ($user, $account, $friendId) {
            $player = User::lockForUpdate()->find($user->id);

            if ($player) {
                $this->updateAccount($player->id, $account);
                DB::table('users')->where('id', $player->id)->update(['last_login' => Carbon::now()]);
            } else {
                $this->freeName($user->id, $account['username']);

                $player = new User([
                    'energy' => config('game.user.start_energy'),
                    'solarion' => config('game.user.start_solarion'),
                    'last_energy_changed' => Carbon::now(),
                    'last_login' => Carbon::now(),
                    'is_tutorial_hidden' => true,
                ]);

                // The values are already in the format of the database.
                $player->setRawAttributes(['id' => $user->id] + $account + $player->getAttributes())->save();
            }

            if (! $player->isStarted()) {
                $capital = Planet::findFreeCapital($friendId) ?: $this->fail('full');

                app(StartManager::class)->start($player, $capital);
            }
        }));
    }

    /**
     * Get the account of the main game.
     *
     * @return array|null
     */
    protected function account($id)
    {
        $row = DB::table('users')->where('id', $id)->first(static::ACCOUNT);

        return $row ? (array) $row : null;
    }

    /**
     * Take over a changed password, a block or a new name.
     */
    protected function syncAccounts(Season $season)
    {
        $ids = Universe::inSeason($season, fn () => DB::table('users')->where('is_bot', false)->pluck('id'));

        foreach ($ids->chunk(200) as $chunk) {
            $accounts = DB::table('users')->whereIn('id', $chunk)->get(['id', ...static::ACCOUNT])->keyBy('id');

            Universe::inSeason($season, function () use ($chunk, $accounts) {
                $players = DB::table('users')->whereIn('id', $chunk)->get(['id', ...static::ACCOUNT])->keyBy('id');

                foreach ($players as $id => $player) {
                    // The account has been deleted.
                    $account = isset($accounts[$id]) ? (array) $accounts[$id] : ['is_enabled' => 0];
                    unset($account['id']);

                    if ($changes = array_diff_assoc($account, (array) $player)) {
                        $this->updateAccount($id, $changes);
                    }
                }
            });
        }
    }

    protected function updateAccount($id, array $account)
    {
        if (isset($account['username'])) {
            $this->freeName($id, $account['username']);
        }

        DB::table('users')->where('id', $id)->update($account);
    }

    /**
     * A bot has to give its name to the real player.
     */
    protected function freeName($id, $username)
    {
        DB::table('users')
            ->where('username', $username)
            ->where('id', '!=', $id)
            ->get(['id'])
            ->each(fn ($user) => DB::table('users')->where('id', $user->id)->update([
                'username' => mb_substr($username, 0, 12).'-'.($user->id % 100000),
            ]));
    }

    /**
     * Put the artifact on a free planet in the center.
     */
    protected function placeArtifact(Season $season)
    {
        if ($season->artifact_planet_id || $season->artifact_at->isFuture()) {
            return;
        }

        $id = Universe::inSeason($season, function () {
            $center = Starmap::SIZE / 2;

            // Everybody can settle on the planets with the first resource. The
            // small ones can be the start planet of a new player.
            $planet = Planet::whereNull('user_id')
                ->where('size', '!=', Planet::SIZE_SMALL)
                ->whereDoesntHave('enemy')
                ->whereDoesntHave('incomingMovements')
                ->where('resource_id', Resource::where('is_unlocked', true)->orderBy('sort_order')->value('id'))
                ->toBase()
                ->get(['id', 'x', 'y'])
                ->sortBy(fn ($planet) => ($planet->x - $center) ** 2 + ($planet->y - $center) ** 2)
                ->first();

            if ($planet) {
                Planet::whereKey($planet->id)->toBase()->update(['name' => static::ARTIFACT_NAME, 'custom_name' => null]);
            }

            return $planet?->id;
        });

        if (! $id) {
            return;
        }

        $season->update(['artifact_planet_id' => $id]);

        $values = [
            'planet' => static::ARTIFACT_NAME,
            'hours' => $this->number($season->hold_time / 3600),
            'time' => $this->time($season->ended_at),
        ];

        Universe::inSeason($season, function () use ($values) {
            app(NewsManager::class)->write('season_artifact', 'season-artifact', $values);

            $this->announce('artifact', $values);

            User::query()->toBase()->increment('sync_version');
        });
    }

    /**
     * Has the artifact got a new holder?
     */
    protected function checkHolder(Season $season)
    {
        if (! $season->artifact_planet_id) {
            return;
        }

        $holder = Universe::inSeason($season, fn () => DB::table('planets')
            ->join('users', 'users.id', '=', 'planets.user_id')
            ->where('planets.id', $season->artifact_planet_id)
            ->first(['users.id', 'users.username']));

        if ((int) $holder?->id === (int) $season->holder_id) {
            return;
        }

        $season->update([
            'holder_id' => $holder?->id,
            'holder_name' => $holder?->username,
            'held_since' => $holder ? Carbon::now() : null,
        ]);

        if ($holder) {
            Universe::inSeason($season, fn () => app(NewsManager::class)->write('season_holder', 'season-artifact', [
                'planet' => static::ARTIFACT_NAME,
                'user' => $holder->username,
                'time' => $this->time($season->winsAt()),
            ]));
        }
    }

    /**
     * End the season and give the rewards in the main game.
     */
    protected function finish(Season $season)
    {
        $players = $this->ranking($season)
            ->filter(fn ($player) => $player['level'] >= static::MIN_LEVEL || $player['id'] === $season->holder_id)
            // Who holds the artifact wins, no matter how strong the others are.
            ->sortByDesc(fn ($player) => $player['id'] === $season->holder_id)
            ->values();

        $results = DB::transaction(function () use ($season, $players) {
            $ids = User::whereIn('id', $players->pluck('id'))->pluck('id')->flip();
            $results = [];

            $players = $players->filter(fn ($player) => $ids->has($player['id']))->values();

            foreach ($players as $i => $player) {
                $reward = $this->reward($i + 1);

                $results[] = $season->results()->create([
                    'user_id' => $player['id'],
                    'place' => $i + 1,
                    'level' => $player['level'],
                    'planet_count' => $player['planet_count'],
                ] + $reward);
            }

            // Always the same order, so two processes can not block each other.
            foreach (collect($results)->sortBy('user_id') as $result) {
                $user = User::lockForUpdate()->find($result->user_id);

                $user->update([
                    'energy' => $user->energy + $result->energy,
                    'last_energy_changed' => Carbon::now(),
                    'solarion' => $user->solarion + $result->solarion,
                ]);
            }

            $season->update([
                'state' => Season::STATE_FINISHED,
                'ended_at' => $season->ended_at->min(Carbon::now()),
                'winner_name' => $players->first()['username'] ?? null,
            ]);

            return $results;
        });

        foreach ($results as $result) {
            $this->message($result->user()->first(), trans('messages.season.message.result', [
                'number' => $season->number,
                'place' => $result->place,
                'winner' => $season->winner_name,
                'energy' => $this->number($result->energy),
                'solarion' => $this->number($result->solarion),
            ]));

            event(new UserUpdated($result->user_id));
        }

        if ($season->winner_name) {
            app(NewsManager::class)->write('season_end', 'achievement-artifact', [
                'number' => $season->number, 'user' => $season->winner_name,
            ]);
        }
    }

    /**
     * Get the reward of a place.
     *
     * @return array
     */
    public function reward($place)
    {
        [$energy, $solarion] = static::REWARDS[$place] ?? static::REWARDS[0];
        $factor = config('game.season.reward_factor');

        return ['energy' => (int) round($energy * $factor), 'solarion' => (int) round($solarion * $factor)];
    }

    /**
     * Get the real players of the season, the best first.
     *
     * @return Collection
     */
    protected function ranking(Season $season)
    {
        return Universe::inSeason($season, fn () => User::where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->withCount('planets')
            ->orderByDesc('experience')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'username' => $user->username,
                'level' => (int) $user->level,
                'planet_count' => (int) $user->planets_count,
            ])
            ->toBase());
    }

    /**
     * Get everything the window needs.
     *
     * @return array
     */
    public function state(User $user)
    {
        $isSeason = Universe::isSeason();
        $userId = (int) $user->id;

        return Universe::inMain(function () use ($isSeason, $userId) {
            $season = Season::running();
            $next = $season ? null : Season::whereIn('state', [Season::STATE_PLANNED, Season::STATE_BUILDING])->orderBy('starts_at')->first();
            $ranking = $season ? $this->ranking($season)->map(fn ($player, $i) => [
                'place' => $i + 1,
                'is_own' => $player['id'] === $userId,
                'is_holder' => $player['id'] === $season->holder_id,
            ] + $player) : collect();

            return [
                'is_season' => $isSeason,
                'season' => $season ? $this->transform($season) + [
                    'player_count' => $ranking->count(),
                    'is_joined' => $ranking->contains('is_own', true),
                    'is_holder' => $season->holder_id === $userId,
                ] : null,
                'next' => $next ? [
                    'number' => $next->number,
                    'speed' => $next->speed,
                    'starts_at' => $next->starts_at->toDateTimeString(),
                    'is_building' => $next->starts_at->isPast(),
                ] : null,
                // The own place is always visible.
                'ranking' => $ranking->filter(fn ($player) => $player['place'] <= 20 || $player['is_own'])->values(),
                'rewards' => collect([1, 2, 3, 0])->map(fn ($place) => ['place' => $place] + $this->reward($place)),
                'last' => $this->results($userId),
            ];
        });
    }

    protected function transform(Season $season)
    {
        $planet = $season->artifact_planet_id
            ? Universe::inSeason($season, fn () => DB::table('planets')->where('id', $season->artifact_planet_id)->first(['id', 'x', 'y']))
            : null;

        return [
            'number' => $season->number,
            'speed' => $season->speed,
            'remaining' => max(0, (int) Carbon::now()->diffInSeconds($season->ended_at)),
            'ended_at' => $season->ended_at->toDateTimeString(),
            'artifact_at' => $season->artifact_at->toDateTimeString(),
            'hold_hours' => round($season->hold_time / 3600, 1),
            'artifact' => $planet ? [
                'id' => (int) $planet->id,
                'name' => static::ARTIFACT_NAME,
                'x' => (int) $planet->x,
                'y' => (int) $planet->y,
                'holder' => $season->holder_name,
                'wins_at' => $season->winsAt()?->toDateTimeString(),
            ] : null,
        ];
    }

    /**
     * Get the finished seasons.
     */
    protected function results($userId)
    {
        return Season::where('state', Season::STATE_FINISHED)
            ->orderByDesc('number')
            ->limit(10)
            ->get()
            ->map(fn (Season $season) => [
                'number' => $season->number,
                'winner' => $season->winner_name,
                'ended_at' => $season->ended_at->toDateTimeString(),
                'own_place' => SeasonResult::where('season_id', $season->id)->where('user_id', $userId)->value('place'),
                'places' => $season->results()->with('user')->orderBy('place')->limit(3)->get()->map(fn (SeasonResult $result) => [
                    'place' => $result->place,
                    'username' => $result->user->username,
                    'level' => $result->level,
                ]),
            ]);
    }

    /**
     * Write to all active players of the used galaxy.
     */
    protected function announce($type, array $values)
    {
        $text = trans("messages.season.message.{$type}", $values);

        User::where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS))
            ->chunkById(200, fn ($users) => $users->each(fn (User $user) => $this->message($user, $text)));
    }

    protected function message(User $user, $text)
    {
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function time(Carbon $time)
    {
        return $time->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
    }

    protected function number($value)
    {
        return Language::number($value);
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['season' => trans("messages.season.error.{$error}")]);
    }
}
