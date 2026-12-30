<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Grid;
use App\Models\ListeningPost;
use App\Models\ListeningReport;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Scouts hide listening posts on foreign planets. The target can find them,
 * destroy them or let them send wrong numbers.
 */
class EspionageManager
{
    /**
     * So many reports of a post are kept.
     */
    const REPORTS = 8;

    /**
     * The wrong numbers are so much smaller or bigger, in percent.
     */
    const FACTORS = [
        ListeningPost::MODE_WEAK => [15, 40],
        ListeningPost::MODE_STRONG => [250, 400],
    ];

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.espionage.is_enabled');
    }

    /**
     * Why can the player not hide a post on the planet?
     *
     * @return string|null
     */
    public function obstacle(User $user, Planet $planet)
    {
        if (! $this->isEnabled() || ! $planet->user_id || $planet->user_id == $user->id || $user->isCompanionOf($planet->user)) {
            return 'disabled';
        }

        $flying = Movement::where('user_id', $user->id)->where('has_post', true)->pluck('end_id');

        if ($flying->contains($planet->id) || ListeningPost::where('user_id', $user->id)->where('planet_id', $planet->id)->exists()) {
            return 'exists';
        }

        if ($flying->count() + ListeningPost::where('user_id', $user->id)->count() >= config('game.espionage.max_count')) {
            return 'count';
        }

        return $user->hasEnergy(config('game.espionage.cost')) ? null : 'energy';
    }

    /**
     * Pay for the post, the scouts take it with them.
     *
     * @throws ValidationException
     */
    public function pay(User $user, Planet $planet)
    {
        $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $obstacle = $this->obstacle($user, $planet);

        if ($obstacle) {
            $this->fail($obstacle);
        }

        $user->decrementEnergy((int) config('game.espionage.cost'));

        event(new UserUpdated($user->id));
    }

    /**
     * The scouts had to turn around, the post comes back.
     */
    public function refund(Movement $movement)
    {
        if ($movement->has_post) {
            $movement->user->incrementEnergy((int) config('game.espionage.cost'));
        }
    }

    /**
     * Hide the post after a successful scout.
     */
    public function plant(Movement $movement, BattleLog $battleLog)
    {
        $planet = $movement->end;

        if (! $movement->has_post || $battleLog->winner != BattleLog::WINNER_ATTACKER || ! $planet->user_id || ! $this->isEnabled()) {
            return null;
        }

        $units = $movement->units()->get();
        $strength = app(TechnologyManager::class)->tune($movement->user, $units, movement: $movement)
            ->sum(fn (Unit $unit) => $unit->detection * $unit->pivot->quantity);

        return ListeningPost::updateOrCreate(['user_id' => $movement->user_id, 'planet_id' => $planet->id], [
            'target_id' => $planet->user_id,
            'strength' => min(4000000000, (int) $strength),
            'is_found' => false,
            'mode' => null,
            'report_at' => Carbon::now()->addSeconds(config('game.espionage.interval')),
            'expires_at' => Carbon::now()->addSeconds(config('game.espionage.duration')),
        ]);
    }

    /**
     * Send the reports and remove the old posts.
     *
     * @return int
     */
    public function run(int $limit = 100)
    {
        $now = Carbon::now();

        $ids = ListeningPost::where(fn ($query) => $query->where('report_at', '<=', $now)->orWhere('expires_at', '<=', $now))
            ->orderBy('report_at')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $post = ListeningPost::with('planet.user', 'user')->lockForUpdate()->find($id);

                if (! $post) {
                    return;
                }

                if ($post->planet->user_id != $post->target_id || $post->user->isCompanionOf($post->planet->user)) {
                    $this->remove($post, 'lost');

                    return;
                }

                if ($post->expires_at->isPast()) {
                    $this->remove($post, 'expired');

                    return;
                }

                if (! $this->isEnabled()) {
                    return;
                }

                $this->report($post);
            });
        }

        return $ids->count();
    }

    /**
     * Get everything for the window.
     *
     * @return array
     */
    public function state(User $user)
    {
        $posts = ListeningPost::with('planet', 'target')
            ->with(['reports' => fn ($query) => $query->orderByDesc('id')])
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();
        $names = [
            'resources' => Resource::all()->keyBy('id'),
            'units' => Unit::all()->keyBy('id'),
        ];
        $sweepAt = $user->swept_at?->copy()->addSeconds(config('game.espionage.sweep_cooldown'));

        return [
            'is_enabled' => $this->isEnabled(),
            'max_count' => (int) config('game.espionage.max_count'),
            'check_cost' => (int) config('game.espionage.check_cost'),
            'sweep_cost' => $this->sweepCost($user),
            'sweep_remaining' => $sweepAt?->isFuture() ? (int) ceil(Carbon::now()->diffInSeconds($sweepAt, true)) : 0,
            'energy' => (int) $user->energy,
            'posts' => $posts->map(fn (ListeningPost $post) => [
                'id' => $post->id,
                'planet' => $this->place($post->planet),
                'username' => $post->target->username,
                'report_at' => $post->report_at->toDateTimeString(),
                'expires_at' => $post->expires_at->toDateTimeString(),
                'reports' => $post->reports->values()->map(fn (ListeningReport $report, $index) => [
                    'id' => $report->id,
                    'created_at' => $report->created_at->toDateTimeString(),
                    'verdict' => $report->verdict,
                    'can_check' => ! $index && ! $report->verdict,
                    'defense' => (int) $report->data['defense'],
                    'resources' => $this->name($report->data['resources'], $names['resources']),
                    'units' => $this->name($report->data['units'], $names['units']),
                    'fleets' => $report->data['fleets'],
                ]),
            ]),
            // The target only sees what was found.
            'found' => ListeningPost::with('planet', 'user')
                ->where('target_id', $user->id)
                ->where('is_found', true)
                ->whereHas('planet', fn ($query) => $query->where('user_id', $user->id))
                ->orderBy('id')
                ->get()
                ->map(fn (ListeningPost $post) => [
                    'id' => $post->id,
                    'planet' => $this->place($post->planet),
                    'username' => $post->user->username,
                    'mode' => $post->mode,
                    'expires_at' => $post->expires_at->toDateTimeString(),
                ]),
        ];
    }

    /**
     * Is the last report true? The answer is not always clear.
     *
     * @throws ValidationException
     */
    public function check(User $user, $id)
    {
        DB::transaction(function () use ($user, $id) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $post = ListeningPost::where('user_id', $user->id)->with('planet')->lockForUpdate()->find($id);
            $report = $post?->reports()->orderByDesc('id')->first();

            if (! $report || $report->verdict) {
                $this->fail('gone');
            }

            $this->charge($user, (int) config('game.espionage.check_cost'));

            $chance = $this->chance($post->strength, $this->detection($post->planet), 30, 90);

            $report->update(['verdict' => match (true) {
                mt_rand(1, 100) > $chance => ListeningReport::VERDICT_UNCLEAR,
                $report->is_fake => ListeningReport::VERDICT_FAKE,
                default => ListeningReport::VERDICT_REAL,
            }]);
        });
    }

    /**
     * Remove an own post.
     *
     * @throws ValidationException
     */
    public function dismantle(User $user, $id)
    {
        if (! ListeningPost::where('user_id', $user->id)->whereKey($id)->delete()) {
            $this->fail('gone');
        }
    }

    /**
     * Search the own planets for foreign posts.
     *
     * @throws ValidationException
     *
     * @return int
     */
    public function sweep(User $user)
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $this->isEnabled()) {
                $this->fail('disabled');
            }

            if ($user->swept_at && $user->swept_at->copy()->addSeconds(config('game.espionage.sweep_cooldown'))->isFuture()) {
                $this->fail('cooldown');
            }

            $this->charge($user, $this->sweepCost($user));
            $user->update(['swept_at' => Carbon::now()]);

            $posts = ListeningPost::with('planet')
                ->where('target_id', $user->id)
                ->where('is_found', false)
                ->whereHas('planet', fn ($query) => $query->where('user_id', $user->id))
                ->lockForUpdate()
                ->get()
                ->filter(fn (ListeningPost $post) => mt_rand(1, 100) <= $this->chance($this->detection($post->planet), $post->strength, 20, 95));

            $posts->each(fn (ListeningPost $post) => $post->update(['is_found' => true]));

            return $posts->count();
        });
    }

    /**
     * Destroy a found post or let it send wrong numbers.
     *
     * @throws ValidationException
     */
    public function respond(User $user, $id, $action)
    {
        DB::transaction(function () use ($user, $id, $action) {
            $post = ListeningPost::where('target_id', $user->id)->where('is_found', true)->lockForUpdate()->find($id);

            if (! $post || $post->planet->user_id != $user->id) {
                $this->fail('gone');
            }

            if ($action === 'destroy') {
                $this->remove($post, 'lost');
            } else {
                $post->update(['mode' => isset(static::FACTORS[$action]) ? $action : null]);
            }
        });
    }

    /**
     * Bots search sometimes and answer with a random trick.
     */
    public function playBot(User $bot)
    {
        if (! $this->isEnabled() || mt_rand(1, 10) > 1) {
            return;
        }

        $isCooled = ! $bot->swept_at || $bot->swept_at->copy()->addSeconds(config('game.espionage.sweep_cooldown'))->isPast();

        if ($isCooled && $bot->energy > $this->sweepCost($bot) * 10) {
            $this->sweep($bot);
        }

        ListeningPost::where('target_id', $bot->id)
            ->where('is_found', true)
            ->whereNull('mode')
            ->whereHas('planet', fn ($query) => $query->where('user_id', $bot->id))
            ->pluck('id')
            ->each(fn ($id) => $this->respond($bot, $id, ['destroy', 'destroy', ListeningPost::MODE_WEAK, ListeningPost::MODE_STRONG][mt_rand(0, 3)]));
    }

    /**
     * Write the report about the planet.
     *
     * @return ListeningReport
     */
    public function report(ListeningPost $post)
    {
        $data = $this->look($post->planet);
        $isFake = isset(static::FACTORS[$post->mode]);

        $report = $post->reports()->create([
            'data' => $isFake ? $this->falsify($data, $post->mode) : $data,
            'is_fake' => $isFake,
        ]);

        $old = $post->reports()->orderByDesc('id')->limit(100)->pluck('id')->slice(static::REPORTS);
        ListeningReport::whereKey($old->all())->delete();

        $post->update(['report_at' => Carbon::now()->addSeconds(config('game.espionage.interval'))]);

        event(new UserUpdated($post->user_id));

        return $report;
    }

    /**
     * Get the detection of the scouts and the buildings of the planet.
     *
     * @return int
     */
    public function detection(Planet $planet)
    {
        $grids = $planet->grids()->with('building')->whereNotNull('building_id')->get()
            ->filter(fn (Grid $grid) => $grid->building->type == Building::TYPE_SCOUT);

        $factor = app(TechnologyManager::class)->factor($planet->user, TechnologyManager::COUNTER);

        return (int) round($factor * ($this->units($planet)->sum(fn (Unit $unit) => $unit->detection * $unit->available)
            + $grids->sum(fn (Grid $grid) => $grid->building->applyModifiers(['level' => $grid->level])->detection)));
    }

    /**
     * Who has the better technology? In percent.
     *
     * @return int
     */
    protected function chance($own, $other, $min, $max)
    {
        return (int) max($min, min($max, round(100 * $own / max(1, $own + $other))));
    }

    /**
     * Get the units on the planet with the values of their owner.
     *
     * @return \Illuminate\Support\Collection|Unit[]
     */
    protected function units(Planet $planet)
    {
        return app(StorageManager::class)->hangar($planet, $planet->user, [
            Unit::TYPE_TRANSPORTER, Unit::TYPE_SCOUT, Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER, Unit::TYPE_SETTLER,
            Unit::TYPE_MINER, Unit::TYPE_SENTRY,
        ]);
    }

    /**
     * Look at the planet.
     *
     * @return array
     */
    protected function look(Planet $planet)
    {
        $units = $this->units($planet);
        $bonus = 1 + app(DiscoveryManager::class)->defenseBonus($planet);

        $buildings = $planet->grids()->with('building')->whereNotNull('building_id')->get()
            ->filter(fn (Grid $grid) => $grid->building->type == Building::TYPE_DEFENSIVE)
            ->sum(fn (Grid $grid) => $grid->building->applyModifiers(['level' => $grid->level])->defense);

        return [
            'resources' => $planet->stocks()->get()
                ->mapWithKeys(fn ($stock) => [$stock->resource_id => (int) $stock->quantity])
                ->filter()
                ->all(),
            'units' => $units->mapWithKeys(fn (Unit $unit) => [$unit->id => (int) $unit->available])->all(),
            'defense' => (int) round(($units->sum(fn (Unit $unit) => $unit->defense * $unit->available) + $buildings) * $bonus),
            'fleets' => Movement::with('end', 'units')
                ->where('start_id', $planet->id)
                ->where('user_id', $planet->user_id)
                ->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY, Movement::TYPE_SUPPORT, Movement::TYPE_TRANSPORT])
                ->orderBy('ended_at')
                ->limit(5)
                ->get()
                ->map(fn (Movement $movement) => [
                    'type' => match ((int) $movement->type) {
                        Movement::TYPE_ATTACK => 'attack',
                        Movement::TYPE_OCCUPY => 'occupy',
                        Movement::TYPE_SUPPORT => 'support',
                        default => 'transport',
                    },
                    'planet' => $movement->end->display_name,
                    'quantity' => (int) $movement->units->sum('pivot.quantity'),
                    'ended_at' => $movement->ended_at->toDateTimeString(),
                ])
                ->all(),
        ];
    }

    /**
     * Change the numbers. Fleets are never mentioned in a wrong report.
     *
     * @return array
     */
    protected function falsify(array $data, $mode)
    {
        $change = fn ($value) => (int) round($value * mt_rand(...static::FACTORS[$mode]) / 100);
        $isStrong = $mode === ListeningPost::MODE_STRONG;

        // An empty planet needs some invented fighters.
        if ($isStrong && ! array_filter($data['units']) && ($fighter = Unit::findByType(Unit::TYPE_FIGHTER))) {
            $data['units'][$fighter->id] = mt_rand(20, 60);
            $data['defense'] += $fighter->defense * $data['units'][$fighter->id];
        }

        return [
            'resources' => array_map($change, $data['resources']),
            'units' => array_map($change, $data['units']),
            'defense' => $change($data['defense']),
            'fleets' => [],
        ];
    }

    /**
     * Remove the post and tell it the owner.
     */
    protected function remove(ListeningPost $post, $reason)
    {
        $post->delete();

        event(new UserUpdated($post->user_id));

        if ($post->user->is_bot) {
            return;
        }

        $text = trans("messages.espionage.message_{$reason}", ['planet' => $post->planet->display_name]);
        $message = Message::create([
            'recipient_id' => $post->user_id, 'type' => MailboxManager::TYPE_SPY, 'message' => $text,
        ]);

        $post->user->notify(new MessageSended($message->id, false));
    }

    /**
     * @return int
     */
    protected function sweepCost(User $user)
    {
        return (int) config('game.espionage.sweep_cost') * max(1, $user->planets()->count());
    }

    /**
     * @throws ValidationException
     */
    protected function charge(User $user, int $energy)
    {
        if (! $user->hasEnergy($energy)) {
            $this->fail('energy');
        }

        $user->decrementEnergy($energy);

        event(new UserUpdated($user->id));
    }

    /**
     * @return array
     */
    protected function place(Planet $planet)
    {
        return ['id' => $planet->id, 'name' => $planet->display_name, 'x' => $planet->x, 'y' => $planet->y];
    }

    /**
     * @return array
     */
    protected function name(array $quantities, $items)
    {
        return collect($quantities)
            ->filter(fn ($quantity, $id) => $quantity > 0 && $items->has($id))
            ->map(fn ($quantity, $id) => [
                'id' => (int) $id,
                'name' => $items->get($id)->translation('name'),
                'quantity' => (int) $quantity,
            ])
            ->values()
            ->all();
    }

    /**
     * @throws ValidationException
     */
    protected function fail($error)
    {
        throw ValidationException::withMessages(['espionage' => trans("messages.espionage.error.{$error}")]);
    }
}
