<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\BattleLog;
use App\Models\Contract;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The mercenary exchange: players pay others for deliveries and spying.
 */
class ContractManager
{
    /**
     * From this multiple of the value the bots deliver something.
     */
    const BOT_DELIVER_FACTOR = 1.2;

    /**
     * The bots pay between these multiples of the value.
     */
    const BOT_PAY_FACTOR = [1.1, 1.5];

    /**
     * The mercenaries need some time to reach the convoy, in seconds.
     */
    const ESCORT_TIME = 300;

    public function __construct(protected MarketManager $marketManager, protected StorageManager $storageManager)
    {
    }

    /**
     * Ask for resources or units.
     *
     * @param Resource|Unit $item
     *
     * @throws ValidationException
     *
     * @return Contract
     */
    public function requestDelivery(User $user, $item, int $quantity, int $reward)
    {
        [$min, $max] = $this->marketManager->priceRange($item, $quantity);
        $this->checkReward($reward, $min, $max);

        return $this->create($user, [
            'type' => Contract::TYPE_DELIVERY,
            $item instanceof Unit ? 'unit_id' : 'resource_id' => $item->id,
            'quantity' => $quantity,
            'reward' => $reward,
        ]);
    }

    /**
     * Ask for a report about a planet.
     *
     * @throws ValidationException
     *
     * @return Contract
     */
    public function requestScout(User $user, Planet $planet, int $reward)
    {
        $this->checkReward($reward, (int) config('game.contract.scout_min'), (int) config('game.contract.scout_max'));
        $this->checkTarget($user, $planet->user, 'planet_id');

        return $this->create($user, [
            'type' => Contract::TYPE_SCOUT,
            'planet_id' => $planet->id,
            'reward' => $reward,
        ]);
    }

    /**
     * Ask for combat ships which protect the own convoy.
     *
     * @throws ValidationException
     *
     * @return Contract
     */
    public function requestEscort(User $user, $movementId, int $quantity, int $reward)
    {
        $this->checkReward($reward, (int) config('game.contract.escort_min'), (int) config('game.contract.escort_max'));

        $movement = Movement::with('resources')->where('user_id', $user->id)->find($movementId);

        if (! config('game.convoy.is_enabled') || ! $movement?->isConvoy() || $movement->remaining < static::ESCORT_TIME) {
            $this->fail('contract', trans('messages.contract.no_convoy'));
        }

        if (Contract::where('movement_id', $movement->id)->exists()) {
            $this->fail('contract', trans('messages.contract.has_escort'));
        }

        return $this->create($user, [
            'type' => Contract::TYPE_ESCORT,
            'movement_id' => $movement->id,
            'quantity' => $quantity,
            'reward' => $reward,
        ]);
    }

    /**
     * Get the open contract for the protection of the convoy.
     *
     * @return Contract|null
     */
    public function escortOf(Movement $movement)
    {
        return config('game.contract.is_enabled')
            ? Contract::where('type', Contract::TYPE_ESCORT)->where('movement_id', $movement->id)->first()
            : null;
    }

    /**
     * The convoy has arrived or is lost. The mercenaries are paid for the ships which are still there.
     */
    public function settleEscort(Movement $movement, Collection $escorts)
    {
        $contract = Contract::where('type', Contract::TYPE_ESCORT)->where('movement_id', $movement->id)->lockForUpdate()->first();

        if (! $contract) {
            return;
        }

        $ships = $escorts->where('user_id', '!=', $contract->user_id)
            ->groupBy('user_id')
            ->map(fn ($fleets) => $fleets->sum(fn (Movement $fleet) => $fleet->units->sum('pivot.quantity')))
            ->filter();
        $needed = max($contract->quantity, $ships->sum());
        $users = User::whereKey($ships->keys()->push($contract->user_id))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $client = $users->get($contract->user_id);

        foreach ($ships as $userId => $quantity) {
            $payment = (int) floor($contract->reward * $quantity / $needed);
            $contract->paid += $payment;

            $this->message($users->get($userId), 'escorted', [
                'user' => $client->username,
                'energy' => $this->number($this->reward($users->get($userId), $payment)),
            ]);
        }

        $client->incrementEnergy($contract->deposit);
        $this->message($client, $ships->isEmpty() ? 'escort_missing' : 'escort_done', [
            'count' => $this->number($ships->sum()),
            'energy' => $this->number($contract->deposit),
        ]);

        $contract->delete();
    }

    /**
     * Is it possible to order something against the player?
     *
     * @throws ValidationException
     */
    public function checkTarget(User $user, ?User $target, $field)
    {
        if (! $target || $user->is($target) || $user->isCompanionOf($target)) {
            $this->fail($field, trans('messages.contract.wrong_target'));
        }

        $reason = app(FairnessManager::class)->blockReason($user, $target);

        if ($reason) {
            $this->fail($field, trans("messages.fairness.blocked_{$reason}"));
        }
    }

    protected function create(User $user, array $values)
    {
        return DB::transaction(function () use ($user, $values) {
            $user = User::lockForUpdate()->findOrFail($user->id);

            $this->checkEnabled();

            $limit = (int) config('game.contract.limit');

            if (Contract::where('user_id', $user->id)->count() >= $limit) {
                $this->fail('contract', trans('messages.contract.limit', ['count' => $limit]));
            }

            $this->pay($user, $values['reward']);

            return Contract::create($values + [
                'user_id' => $user->id,
                'expires_at' => Carbon::now()->addSeconds((int) config('game.contract.lifetime')),
            ]);
        });
    }

    /**
     * Deliver the wanted item, also in parts.
     *
     * @throws ValidationException
     */
    public function deliver(User $user, $contractId, int $quantity)
    {
        DB::transaction(function () use ($user, $contractId, $quantity) {
            $this->checkEnabled();

            $contract = Contract::open()->where('type', Contract::TYPE_DELIVERY)->lockForUpdate()->find($contractId);

            if (! $contract) {
                $this->fail('contract', trans('messages.contract.gone'));
            }

            [$user, $client] = $this->lock($user, $contract);

            if ($user->is($client)) {
                $this->fail('contract', trans('messages.contract.own'));
            }

            if ($quantity < 1 || $quantity > $contract->remaining) {
                $this->fail('contract', trans('messages.contract.too_much', ['count' => $this->number($contract->remaining)]));
            }

            if ($quantity > $this->storageManager->available($user, $contract->item)) {
                $this->fail('contract', trans('messages.market.not_enough'));
            }

            $this->storageManager->take($user, $contract->item, $quantity);
            app(MovementManager::class)->deliver($user, $client, $contract->item, $quantity);

            $delivered = $contract->delivered + $quantity;

            // The last delivery gets the whole rest, so no energy gets lost.
            $payment = $delivered === $contract->quantity
                ? $contract->deposit
                : max(0, (int) floor($contract->reward * ($delivered / $contract->quantity)) - $contract->paid);

            $contract->fill(['delivered' => $delivered, 'paid' => $contract->paid + $payment]);
            $contract->remaining ? $contract->save() : $contract->delete();

            $this->reward($user, $payment);

            foreach ([$user, $client] as $player) {
                event(new PlanetUpdated($player->capital_id));
                app(TaskManager::class)->track($player, TaskManager::MARKET);
            }

            if ($payment) {
                app(NewsManager::class)->sale(
                    $contract->unit_id ? 'unit' : 'resource', $contract->unit_id ?: $contract->resource_id, $quantity, $payment
                );
            }

            $values = ['quantity' => $this->number($quantity), 'item' => $contract->item->translation('name')];

            $this->message($client, $contract->remaining ? 'part' : 'delivered', $values + [
                'user' => $user->username,
                'remaining' => $this->number($contract->remaining),
            ]);
        });
    }

    /**
     * Pay for a successful scout and send the report to the clients.
     */
    public function scouted(BattleLog $battleLog)
    {
        if (! $battleLog->defender_id || $battleLog->winner != BattleLog::WINNER_ATTACKER) {
            return;
        }

        $ids = Contract::open()
            ->where('type', Contract::TYPE_SCOUT)
            ->where('planet_id', $battleLog->end_id)
            ->whereNotIn('user_id', [$battleLog->attacker_id, $battleLog->defender_id])
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($battleLog, $id) {
                $contract = Contract::lockForUpdate()->find($id);

                if (! $contract) {
                    return;
                }

                [$user, $client] = $this->lock($battleLog->attacker, $contract);

                $contract->delete();
                $income = $this->reward($user, $contract->deposit);

                $this->message($user, 'scouted', [
                    'planet' => $battleLog->end_name,
                    'energy' => $this->number($income),
                ]);
                $this->message($client, 'report', [
                    'user' => $user->username,
                    'planet' => $battleLog->end_name,
                    'report' => $this->report($battleLog),
                ]);
            });
        }
    }

    /**
     * Write down what the scout has seen.
     *
     * @return string
     */
    protected function report(BattleLog $battleLog)
    {
        $lines = [
            'resources' => $battleLog->resources()->get()
                ->filter(fn ($resource) => $resource->pivot->quantity > 0)
                ->map(fn ($resource) => $resource->translation('name').': '.$this->number($resource->pivot->quantity)),
            'units' => $battleLog->defenderUnits()->get()
                ->filter(fn ($unit) => $unit->pivot->quantity > $unit->pivot->losses)
                ->map(fn ($unit) => $unit->translation('name').': '.$this->number($unit->pivot->quantity - $unit->pivot->losses)),
            'buildings' => $battleLog->buildings()->get()
                ->map(fn ($building) => $building->translation('name').' ('.$building->pivot->level.')'),
        ];

        return collect($lines)->map(
            fn ($values, $type) => trans("messages.contract.report_{$type}").': '.($values->implode(', ') ?: trans('messages.contract.report_none'))
        )->implode("\n");
    }

    /**
     * Take back a contract. The rest of the reward is refunded.
     *
     * @throws ValidationException
     */
    public function cancel(User $user, $contractId)
    {
        DB::transaction(function () use ($user, $contractId) {
            $contract = Contract::where('user_id', $user->id)->lockForUpdate()->find($contractId);

            if (! $contract) {
                $this->fail('contract', trans('messages.contract.gone'));
            }

            // Who is already on the way must not lose the reward.
            if ($contract->movement_id && Movement::where('target_id', $contract->movement_id)
                ->where('type', Movement::TYPE_ESCORT)->where('user_id', '!=', $user->id)->exists()) {
                $this->fail('contract', trans('messages.contract.escort_started'));
            }

            $this->refund($contract);
        });
    }

    /**
     * Refund the expired contracts.
     *
     * @return int
     */
    public function run(int $limit = 100)
    {
        $count = 0;

        foreach (Contract::where('expires_at', '<=', Carbon::now())->whereDoesntHave('movement')->orderBy('id')->limit($limit)->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id) {
                $contract = Contract::where('expires_at', '<=', Carbon::now())->lockForUpdate()->find($id);

                if (! $contract) {
                    return 0;
                }

                $this->refund($contract);
                $this->message($contract->user, 'expired', [
                    'contract' => $this->title($contract),
                    'energy' => $this->number($contract->deposit),
                ]);

                return 1;
            });
        }

        return $count;
    }

    /**
     * Get the short description of a contract.
     *
     * @return string
     */
    public function title(Contract $contract)
    {
        if ($contract->type === Contract::TYPE_ESCORT) {
            return trans('messages.contract.types.escort');
        }

        return $contract->type === Contract::TYPE_SCOUT
            ? trans('messages.contract.scout_title', ['planet' => $contract->planet?->display_name])
            : trans('messages.contract.delivery_title', [
                'quantity' => $this->number($contract->remaining),
                'item' => $contract->item?->translation('name'),
            ]);
    }

    /**
     * Let the bot use the exchange.
     */
    public function playBot(User $bot)
    {
        if (! config('game.contract.is_enabled') || ! config('game.bot.can_trade')) {
            return;
        }

        try {
            if (mt_rand(1, 100) <= 40) {
                $this->deliverAsBot($bot);
            }

            if (mt_rand(1, 100) <= 10) {
                $this->requestAsBot($bot);
            }
        } catch (ValidationException $e) {
            // Somebody was faster.
        }
    }

    /**
     * Deliver a part of the own stock to a player who pays well.
     */
    public function deliverAsBot(User $bot)
    {
        $stocks = $this->storageManager->resourceQuantities($bot)['planet'];

        $contract = Contract::open()
            ->with('resource')
            ->where('type', Contract::TYPE_DELIVERY)
            ->whereIn('resource_id', $stocks->filter(fn ($quantity) => $quantity >= 2)->keys())
            ->whereHas('user', fn ($query) => $query->where('is_bot', false))
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->first(fn (Contract $contract) => $contract->reward >= $this->marketManager->value($contract->item) * $contract->quantity * static::BOT_DELIVER_FACTOR);

        if ($contract) {
            $this->deliver($bot, $contract->id, min($contract->remaining, (int) floor($stocks->get($contract->resource_id) / 2)));
        }
    }

    /**
     * Ask for a resource, so the players can earn energy.
     */
    public function requestAsBot(User $bot)
    {
        if (Contract::where('user_id', $bot->id)->exists()) {
            return;
        }

        $resource = Resource::inRandomOrder()->first();
        $value = $resource ? $this->marketManager->value($resource) : 0;

        // A bot never spends more than a fourth of its energy.
        $quantity = $value > 0 ? min(100 * $bot->level, (int) floor($bot->energy / 4 / $value / static::BOT_PAY_FACTOR[1])) : 0;

        if ($quantity < 20) {
            return;
        }

        [$min, $max] = $this->marketManager->priceRange($resource, $quantity);
        $reward = (int) round($value * $quantity * mt_rand(static::BOT_PAY_FACTOR[0] * 100, static::BOT_PAY_FACTOR[1] * 100) / 100);

        $this->requestDelivery($bot, $resource, $quantity, min($max, max($min, $reward)));
    }

    /**
     * Take the energy of the client.
     *
     * @throws ValidationException
     */
    protected function pay(User $user, int $energy)
    {
        if (! $user->hasEnergy($energy)) {
            $this->fail('reward', trans('messages.market.no_energy'));
        }

        $user->decrementEnergy($energy);
    }

    /**
     * Pay the mercenary. The fee is the same as on the market.
     *
     * @return int
     */
    protected function reward(User $user, int $energy)
    {
        $income = $this->marketManager->income($energy, $user);

        $user->incrementEnergy($income);
        $this->marketManager->tax($energy);

        return $income;
    }

    protected function refund(Contract $contract)
    {
        User::lockForUpdate()->findOrFail($contract->user_id)->incrementEnergy($contract->deposit);

        $contract->delete();
    }

    /**
     * Lock both players, always in the same order.
     *
     * @return User[]
     */
    protected function lock(User $user, Contract $contract)
    {
        $users = User::whereKey([$user->id, $contract->user_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$users->get($user->id), $users->get($contract->user_id)];
    }

    protected function checkEnabled()
    {
        if (! config('game.contract.is_enabled')) {
            $this->fail('contract', trans('messages.contract.disabled'));
        }
    }

    protected function checkReward(int $reward, int $min, int $max)
    {
        if ($reward < $min || $reward > $max) {
            $this->fail('reward', trans('messages.contract.reward_range', ['min' => $this->number($min), 'max' => $this->number($max)]));
        }
    }

    protected function message(User $user, $type, array $values)
    {
        if ($user->is_bot) {
            return;
        }

        $text = trans("messages.contract.message_{$type}", $values);
        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));

        app(DiscordManager::class)->notify($user, 'market', trans('messages.contract.singular'), $text);
    }

    protected function number($value)
    {
        return number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');
    }

    protected function fail($field, $message)
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
