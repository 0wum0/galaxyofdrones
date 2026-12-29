<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\MarketOffer;
use App\Models\Message;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The market: players sell resources and units for energy.
 */
class MarketManager
{
    /**
     * The bots pay less than they take, otherwise somebody could make energy
     * by moving the same goods in a circle.
     */
    const BOT_BUY_FACTOR = 1.3;

    const BOT_SELL_FACTOR = [1.5, 2.2];

    const BOT_OFFER_LIMIT = 2;

    public function __construct(protected StorageManager $storageManager)
    {
    }

    /**
     * Get the energy value of one piece.
     *
     * @param \App\Models\Resource|Unit $item
     *
     * @return float
     */
    public function value($item)
    {
        return (float) ($item instanceof Unit ? $item->train_cost : $item->efficiency);
    }

    /**
     * Get the lowest and the highest price for the quantity.
     *
     * @return int[]
     */
    public function priceRange($item, $quantity)
    {
        $value = $this->value($item) * $quantity;
        $min = max(1, (int) ceil($value * config('game.market.min_factor')));

        return [$min, max($min, (int) floor($value * config('game.market.max_factor')))];
    }

    /**
     * Get all items with their value and the own quantity.
     *
     * @return \Illuminate\Support\Collection
     */
    public function items(User $user)
    {
        $list = fn ($kind, $items, array $quantities) => $items->toBase()->map(fn ($item) => [
            'key' => "{$kind}-{$item->id}",
            'kind' => $kind,
            'id' => $item->id,
            'name' => $item->translation('name'),
            'value' => $this->value($item),
            'available' => (int) ($quantities['storage']->get($item->id, 0) + $quantities['planet']->get($item->id, 0)),
        ]);

        return $list('resource', Resource::newModelInstance()->findAllOrderBySortOrder(), $this->storageManager->resourceQuantities($user))
            ->concat($list('unit', Unit::newModelInstance()->findAllOrderBySortOrder(), $this->storageManager->unitQuantities($user)))
            ->values();
    }

    /**
     * Offer the goods. They leave the player immediately.
     *
     * @return MarketOffer
     */
    public function create(User $user, $item, int $quantity, int $price)
    {
        return DB::transaction(function () use ($user, $item, $quantity, $price) {
            $user = User::lockForUpdate()->findOrFail($user->id);

            if (! config('game.market.is_enabled')) {
                $this->fail('offer', trans('messages.market.disabled'));
            }

            $limit = $this->offerLimit($user);

            if (MarketOffer::where('user_id', $user->id)->count() >= $limit) {
                $this->fail('offer', trans('messages.market.limit', ['count' => $limit]));
            }

            if ($quantity > $this->storageManager->available($user, $item)) {
                $this->fail('quantity', trans('messages.market.not_enough'));
            }

            [$min, $max] = $this->priceRange($item, $quantity);

            if ($price < $min || $price > $max) {
                $this->fail('price', trans('messages.market.price_range', ['min' => $this->number($min), 'max' => $this->number($max)]));
            }

            $this->storageManager->take($user, $item, $quantity);

            $offer = MarketOffer::create([
                'user_id' => $user->id,
                $item instanceof Unit ? 'unit_id' : 'resource_id' => $item->id,
                'quantity' => $quantity,
                'price' => $price,
                'expires_at' => Carbon::now()->addSeconds((int) config('game.market.lifetime')),
            ]);

            $this->updated($user);
            $this->announce($user, $offer);

            return $offer;
        });
    }

    /**
     * Buy the whole offer. The goods go to the mothership of the buyer.
     */
    public function buy(User $buyer, $offerId)
    {
        DB::transaction(function () use ($buyer, $offerId) {
            if (! config('game.market.is_enabled')) {
                $this->fail('offer', trans('messages.market.disabled'));
            }

            $offer = MarketOffer::open()->lockForUpdate()->find($offerId);

            if (! $offer) {
                $this->fail('offer', trans('messages.market.gone'));
            }

            // Always in the same order, so two purchases do not wait for each other.
            $users = User::whereKey([$buyer->id, $offer->user_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $buyer = $users->get($buyer->id);
            $seller = $users->get($offer->user_id);

            if ($buyer->is($seller)) {
                $this->fail('offer', trans('messages.market.own'));
            }

            if (! $buyer->hasEnergy($offer->price)) {
                $this->fail('offer', trans('messages.market.no_energy'));
            }

            $income = $this->income($offer->price, $seller);

            $buyer->decrementEnergy($offer->price);
            $seller->incrementEnergy($income);
            $this->tax($offer->price);
            app(MovementManager::class)->deliver($seller, $buyer, $offer->item, $offer->quantity);

            app(WatchManager::class)->trade($seller, $buyer, $offer->price, $this->priceRange($offer->item, $offer->quantity));

            $offer->delete();

            $this->updated($buyer);

            foreach ([$buyer, $seller] as $user) {
                app(TaskManager::class)->track($user, TaskManager::MARKET);
            }

            app(NewsManager::class)->sale(
                $offer->unit_id ? 'unit' : 'resource', $offer->unit_id ?: $offer->resource_id, $offer->quantity, $offer->price
            );

            $this->message($seller, 'sold', $offer, [
                'buyer' => $buyer->username,
                'price' => $this->number($offer->price),
                'income' => $this->number($income),
            ]);
        });
    }

    /**
     * Get the part of the price the seller does not get.
     *
     * @return float
     */
    public function fee(?User $user = null)
    {
        $discount = app(TechnologyManager::class)->values($user)[TechnologyManager::CONTRACT];

        return round(config('game.market.fee') * max(0, 1 - $discount / 100) * (1 - app(CouncilManager::class)->bonus(CouncilManager::TRADE))
            + app(CouncilManager::class)->bonus(CouncilManager::TAX), 4);
    }

    /**
     * How many offers can the player have?
     *
     * @return int
     */
    public function offerLimit(User $user)
    {
        return (int) config('game.market.offer_limit') + app(TechnologyManager::class)->values($user)[TechnologyManager::NETWORK];
    }

    /**
     * Get the energy for the seller without the fee.
     *
     * @return int
     */
    public function income(int $price, ?User $seller = null)
    {
        return max(0, (int) floor(round($price * (1 - $this->fee($seller)), 4)));
    }

    /**
     * Collect the tax of the council, it is a part of the fee.
     */
    public function tax(int $price)
    {
        $council = app(CouncilManager::class);
        $council->collect((int) floor($price * $council->bonus(CouncilManager::TAX)));
    }

    /**
     * Withdraw the own offer.
     */
    public function cancel(User $user, $offerId)
    {
        DB::transaction(function () use ($user, $offerId) {
            $offer = MarketOffer::where('user_id', $user->id)->lockForUpdate()->find($offerId);

            if (! $offer) {
                $this->fail('offer', trans('messages.market.gone'));
            }

            $this->giveBack($offer);
        });
    }

    /**
     * Give the goods of the old offers back.
     *
     * @return int
     */
    public function run(int $limit = 100)
    {
        $count = 0;

        foreach (MarketOffer::where('expires_at', '<=', Carbon::now())->orderBy('id')->limit($limit)->pluck('id') as $id) {
            $count += DB::transaction(function () use ($id) {
                $offer = MarketOffer::where('expires_at', '<=', Carbon::now())->lockForUpdate()->find($id);

                if (! $offer) {
                    return 0;
                }

                $this->giveBack($offer);
                $this->message($offer->user, 'expired', $offer);

                return 1;
            });
        }

        return $count;
    }

    /**
     * A bot buys a cheap offer of a player and sometimes sells something.
     */
    public function playBot(User $bot)
    {
        if (! config('game.market.is_enabled') || ! config('game.bot.can_trade')) {
            return;
        }

        try {
            if (mt_rand(1, 100) <= 40) {
                $this->buyAsBot($bot);
            }

            if (mt_rand(1, 100) <= 20) {
                $this->sellAsBot($bot);
            }
        } catch (ValidationException $e) {
            // Somebody was faster.
        }
    }

    public function buyAsBot(User $bot)
    {
        $offer = MarketOffer::open()
            ->with('resource', 'unit')
            ->where('user_id', '!=', $bot->id)
            ->where('price', '<=', (int) ($bot->energy * 0.25))
            ->whereHas('user', fn ($query) => $query->where('is_bot', false))
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->first(fn (MarketOffer $offer) => $offer->price <= $this->value($offer->item) * $offer->quantity * static::BOT_BUY_FACTOR);

        if ($offer) {
            $this->buy($bot, $offer->id);
        }
    }

    public function sellAsBot(User $bot)
    {
        if (MarketOffer::where('user_id', $bot->id)->count() >= static::BOT_OFFER_LIMIT) {
            return;
        }

        $quantities = $this->storageManager->resourceQuantities($bot)['planet']->filter(fn ($quantity) => $quantity >= 100);

        if ($quantities->isEmpty()) {
            return;
        }

        $resource = Resource::find($quantities->keys()->random());
        $quantity = (int) floor($quantities->get($resource->id) / 2);
        [$min, $max] = $this->priceRange($resource, $quantity);
        [$from, $to] = static::BOT_SELL_FACTOR;
        $price = (int) round($this->value($resource) * $quantity * mt_rand($from * 100, $to * 100) / 100);

        $this->create($bot, $resource, $quantity, min($max, max($min, $price)));
    }

    /**
     * Tell the players about the new offer. The bots offer too much.
     */
    protected function announce(User $seller, MarketOffer $offer)
    {
        if ($seller->is_bot) {
            return;
        }

        $pushIds = app(PushManager::class)->wantedBy('offer');
        $players = User::whereKeyNot($seller->id)->where('is_enabled', true)
            ->where(fn ($query) => $query->whereNotNull('discord_webhook')->orWhereIn('id', $pushIds))
            ->orderBy('id')
            ->get();

        foreach ($players as $player) {
            app(DiscordManager::class)->notify($player, 'offer', trans('messages.discord.offer'), trans('messages.discord.offer_text', [
                'user' => $seller->username,
                'quantity' => $this->number($offer->quantity),
                'item' => $offer->item->translation('name'),
                'price' => $this->number($offer->price),
            ]));
        }
    }

    protected function giveBack(MarketOffer $offer)
    {
        $user = User::lockForUpdate()->findOrFail($offer->user_id);

        $this->storageManager->give($user, $offer->item, $offer->quantity);

        $offer->delete();

        $this->updated($user);
    }

    /**
     * Tell the page that the storage of the mothership has changed.
     */
    protected function updated(User $user)
    {
        event(new PlanetUpdated($user->capital_id));
    }

    protected function message(User $user, $type, MarketOffer $offer, array $values = [])
    {
        if ($user->is_bot) {
            return;
        }

        $text = trans("messages.market.message_{$type}", $values + [
            'quantity' => $this->number($offer->quantity),
            'item' => $offer->item->translation('name'),
        ]);

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));

        app(DiscordManager::class)->notify($user, 'market', trans('messages.market.singular'), $text);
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
