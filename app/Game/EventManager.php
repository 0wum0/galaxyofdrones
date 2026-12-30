<?php

namespace App\Game;

use App\Models\GalaxyEvent;
use App\Models\Message;
use App\Models\Moon;
use App\Models\Planet;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The events of the galaxy.
 */
class EventManager
{
    const MINING = 'mining';

    const ENERGY = 'energy';

    const BUILD = 'build';

    const FLEET = 'fleet';

    const HUNT = 'hunt';

    const MISSION = 'mission';

    /**
     * The moons are stronger. It has its own calendar.
     */
    const ECLIPSE = 'eclipse';

    const ECLIPSE_HOUR = 18;

    /**
     * The types with their icons.
     */
    const TYPES = [
        self::MINING => 'fa-gem',
        self::ENERGY => 'fa-bolt',
        self::BUILD => 'fa-hammer',
        self::FLEET => 'fa-rocket',
        self::HUNT => 'fa-skull-crossbones',
        self::MISSION => 'fa-star',
        self::ECLIPSE => 'fa-moon',
    ];

    /**
     * Players who are away for more days do not get a message.
     */
    const ACTIVE_DAYS = 30;

    /**
     * All events. They are needed for every stock, so they are loaded once.
     *
     * @var Collection|null
     */
    protected $events;

    /**
     * Load the events again.
     */
    public function forget()
    {
        $this->events = null;
    }

    /**
     * Get the current factor, for example 1.5.
     *
     * @return float
     */
    public function factor($type)
    {
        $law = $type === static::MINING ? app(CouncilManager::class)->bonus(CouncilManager::MINING) : 0;

        return 1 + $this->events($type)->filter->isRunning()->sum('bonus') / 100 + $law;
    }

    /**
     * Get the seconds since the time for a production per hour. The seconds
     * during an event count more, no matter when the player looks at it.
     *
     * @return float
     */
    public function seconds($type, ?Carbon $from)
    {
        if (! $from) {
            return 0;
        }

        $now = Carbon::now();
        $seconds = (int) $now->diffInSeconds($from, true);

        foreach ($this->events($type) as $event) {
            $overlap = min($now->timestamp, $event->ended_at->timestamp) - max($from->timestamp, $event->starts_at->timestamp);
            $seconds += max(0, $overlap) * $event->bonus / 100;
        }

        // The council can speed up the mines too.
        return $type === static::MINING
            ? $seconds + app(CouncilManager::class)->seconds(CouncilManager::MINING, $from) * CouncilManager::LAWS[CouncilManager::MINING] / 100
            : $seconds;
    }

    /**
     * Get the running and planned events for the player.
     *
     * @return array
     */
    public function state()
    {
        return $this->events()
            ->filter(fn (GalaxyEvent $event) => $event->ended_at > Carbon::now())
            ->sortBy('starts_at')
            ->map(fn (GalaxyEvent $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'description' => $event->description,
                'icon' => static::TYPES[$event->type] ?? 'fa-star',
                'image' => NewsManager::image("event-{$event->type}"),
                'is_running' => $event->isRunning(),
                'is_eclipse' => $event->type === static::ECLIPSE,
                // Everybody can prepare for it.
                'is_note' => $event->type === static::ECLIPSE,
                'starts_at' => $event->starts_at->toDateTimeString(),
                'ended_at' => $event->ended_at->toDateTimeString(),
            ])
            ->values()
            ->all();
    }

    /**
     * Start and finish the events.
     */
    public function run()
    {
        // Two cronjobs at the same time must not create two events.
        Cache::lock('galaxy-events', 60)->get(function () {
            $this->forget();

            $this->createRand();
            $this->createEclipse();

            $started = GalaxyEvent::where('state', GalaxyEvent::STATE_PLANNED)
                ->where('starts_at', '<=', Carbon::now())
                ->where('ended_at', '>', Carbon::now())
                ->get();

            $finished = GalaxyEvent::where('state', '!=', GalaxyEvent::STATE_FINISHED)
                ->where('ended_at', '<=', Carbon::now())
                ->get();

            $started->each->update(['state' => GalaxyEvent::STATE_RUNNING]);
            $finished->each->update(['state' => GalaxyEvent::STATE_FINISHED]);

            if ($started->merge($finished)->contains('type', static::ECLIPSE)) {
                $this->syncMoons();
            }

            if ($started->isNotEmpty() || $finished->isNotEmpty()) {
                $this->refresh();
            }

            $started->each(fn (GalaxyEvent $event) => $this->announce($event));
            $started->each(fn (GalaxyEvent $event) => app(NewsManager::class)->event($event));
        });
    }

    /**
     * Create a random event after the break.
     */
    protected function createRand()
    {
        if (! config('game.event.is_enabled')) {
            return;
        }

        $last = GalaxyEvent::where('type', '!=', static::ECLIPSE)->orderByDesc('ended_at')->first();

        if ($last && $last->ended_at->copy()->addSeconds(config('game.event.interval')) > Carbon::now()) {
            return;
        }

        $types = array_diff(array_keys(static::TYPES), [static::ECLIPSE, $last?->type]);

        GalaxyEvent::create([
            'type' => $types[array_rand($types)],
            'bonus' => config('game.event.bonus'),
            'starts_at' => Carbon::now(),
            'ended_at' => Carbon::now()->addSeconds(config('game.event.duration')),
        ]);
    }

    /**
     * Plan the next eclipse. It begins in the evening after at least one day.
     */
    protected function createEclipse()
    {
        $days = config('game.event.eclipse_days');

        if (! config('game.event.is_enabled') || ! $days || ! app(MoonManager::class)->isEnabled()) {
            return;
        }

        $last = GalaxyEvent::where('type', static::ECLIPSE)->max('ended_at');

        if ($last && Carbon::parse($last)->addDays($days) > Carbon::now()->addDay()) {
            return;
        }

        $start = Carbon::now(config('game.admin_timezone'))->addDay();
        $evening = $start->copy()->setTime(static::ECLIPSE_HOUR, 0);
        $start = ($evening < $start ? $evening->addDay() : $evening)->utc();

        GalaxyEvent::create([
            'type' => static::ECLIPSE,
            'bonus' => config('game.event.eclipse_bonus'),
            'starts_at' => $start,
            'ended_at' => $start->copy()->addSeconds(config('game.event.eclipse_duration')),
        ]);
    }

    /**
     * The planets save the bonus of the moons.
     */
    public function syncMoons()
    {
        Moon::whereNotNull('user_id')->distinct()->pluck('user_id')
            ->each(fn ($userId) => app(TechnologyManager::class)->sync($userId));
    }

    /**
     * Tell the open pages that the rates have changed.
     */
    protected function refresh()
    {
        User::whereNotNull('started_at')->toBase()->increment('sync_version');
        Planet::whereNotNull('user_id')->toBase()->increment('sync_version');
    }

    /**
     * Write a message to the players.
     */
    protected function announce(GalaxyEvent $event)
    {
        $users = User::where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS));

        $text = trans('messages.event.message', [
            'name' => $event->name,
            'description' => $event->description,
            'time' => $event->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
        ]);

        $users->chunkById(200, function ($users) use ($text) {
            foreach ($users as $user) {
                $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

                $user->notify(new MessageSended($message->id, false));
            }
        });
    }

    /**
     * Get the events.
     *
     * @return Collection|GalaxyEvent[]
     */
    protected function events($type = null)
    {
        $this->events ??= GalaxyEvent::orderBy('id')->get()->groupBy('type');

        return $type ? $this->events->get($type, collect()) : $this->events->flatten(1);
    }
}
