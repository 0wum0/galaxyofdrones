<?php

namespace App\Game;

use App\Http\Controllers\Web\LegalController;
use App\Mail\Letter;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\AndroidApp;
use App\Support\AppleApp;
use App\Support\Language;
use App\Support\Payments\AppStore;
use App\Support\Payments\GooglePlay;
use App\Support\Payments\Payment;
use App\Support\Payments\PayPal;
use App\Support\Payments\Stripe;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sells Solarion. It only belongs to the main galaxy, so nobody can buy a
 * victory in a season.
 */
class ShopManager
{
    const PACKS = ['handful', 'pouch', 'crate', 'vault', 'treasure'];

    /**
     * Most players want this one.
     */
    const POPULAR = 'crate';

    const PROVIDERS = ['stripe' => Stripe::class, 'paypal' => PayPal::class, 'google' => GooglePlay::class, 'apple' => AppStore::class];

    const CURRENCY = 'EUR';

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        return [
            'solarion' => (int) $user->solarion,
            'ads' => app(AdManager::class)->state($user),
            'is_season' => Universe::isSeason(),
            'packs' => $this->packs(),
            'providers' => $this->providers($user),
            'is_test' => collect($this->providers($user))->contains(fn ($provider) => $this->provider($provider)->isTest()),
            'missing' => $user->isAdmin() ? $this->missing() : [],
        ];
    }

    /**
     * Get the packs with a price.
     *
     * @return array
     */
    public function packs()
    {
        $packs = [];

        foreach (static::PACKS as $key) {
            $solarion = (int) config("game.shop.{$key}_solarion");
            $amount = (int) round(config("game.shop.{$key}_price") * 100);

            if ($solarion > 0 && $amount >= 50) {
                $packs[$key] = [
                    'key' => $key,
                    'product' => GooglePlay::product($key),
                    'name' => trans("messages.shop.packs.{$key}"),
                    'image' => NewsManager::image("shop-{$key}"),
                    'solarion' => $solarion,
                    'amount' => $amount,
                    'price' => Language::number($amount / 100, 2).' €',
                    'is_popular' => $key === static::POPULAR,
                ];
            }
        }

        // How much more is it than in the smallest pack?
        $first = reset($packs);

        return array_values(array_map(fn ($pack) => $pack + [
            'bonus' => (int) floor(($pack['solarion'] / $pack['amount']) / ($first['solarion'] / $first['amount']) * 100 + 0.0001) - 100,
        ], $packs));
    }

    /**
     * Get the providers the player can use. A test payment costs nothing, so
     * only the administrator can use it.
     *
     * @return array
     */
    public function providers(User $user)
    {
        if (! $this->isOpen()) {
            return [];
        }

        return array_values(array_filter(array_keys(static::PROVIDERS), fn ($name) => $this->provider($name)->isReady()
            && $this->isAllowed($name)
            && (! $this->provider($name)->isTest() || $user->isAdmin())));
    }

    /**
     * Google Play and Apple do not allow other payments in their apps.
     *
     * @return bool
     */
    protected function isAllowed($name)
    {
        return match ($name) {
            'apple' => AppleApp::isRequest(),
            'google' => ! AppleApp::isRequest() && $this->provider($name)->isUsable(),
            default => ! AppleApp::isRequest() && ! AndroidApp::isFromPlay(),
        };
    }

    /**
     * @return bool
     */
    public function isOpen()
    {
        return config('game.shop.is_enabled') && config('game.shop.tax') && LegalController::isComplete() && ! Universe::isSeason();
    }

    /**
     * What does the administrator still have to do?
     *
     * @return array
     */
    public function missing()
    {
        return array_keys(array_filter([
            'legal' => ! LegalController::isComplete(),
            'tax' => ! config('game.shop.tax'),
            'provider' => ! collect(array_keys(static::PROVIDERS))->contains(fn ($name) => $this->provider($name)->isReady()),
            'shop' => ! config('game.shop.is_enabled'),
            'ads' => ! AdManager::hasGoogle(),
        ]));
    }

    /**
     * Start a purchase.
     *
     * @return array the address of the payment page or everything the app needs
     */
    public function buy(User $user, $key, $name)
    {
        abort_unless(in_array($name, $this->providers($user), true), 404);

        $pack = collect($this->packs())->firstWhere('key', $key);

        abort_unless($pack, 404);

        $limit = (int) config('game.shop.monthly_limit') * 100;
        $spent = (int) Purchase::where('user_id', $user->id)->where('status', Purchase::STATUS_PAID)
            ->where('paid_at', '>=', Carbon::now()->subDays(30))->sum('amount');

        if ($limit && $spent + $pack['amount'] > $limit) {
            throw ValidationException::withMessages(['pack' => trans('messages.shop.limit', ['limit' => $limit / 100])]);
        }

        $purchase = Purchase::create([
            'user_id' => $user->id,
            // Apple only takes this kind of name.
            'token' => $name === 'apple' ? (string) Str::uuid() : Str::random(40),
            'provider' => $name,
            'pack' => $pack['key'],
            'solarion' => $pack['solarion'],
            'amount' => $pack['amount'],
            'currency' => static::CURRENCY,
            'status' => Purchase::STATUS_OPEN,
            'consented_at' => Carbon::now(),
        ]);

        if (in_array($name, ['google', 'apple'], true)) {
            return [
                'product' => GooglePlay::product($pack['key']),
                'account' => GooglePlay::name($user->id),
                'token' => $purchase->token,
            ];
        }

        [$reference, $url] = $this->provider($name)->create(
            $purchase, $this->title($purchase), route('shop_return', $purchase->token), route('home', ['shop' => 'cancelled'])
        );

        $purchase->update(['reference' => $reference]);

        return ['url' => $url];
    }

    /**
     * Ask the provider about the purchase.
     *
     * @return Purchase
     */
    public function check(Purchase $purchase)
    {
        if ($purchase->status === Purchase::STATUS_OPEN && $purchase->reference) {
            $this->apply($purchase->provider, $this->provider($purchase->provider)->check($purchase));
        }

        return $purchase->fresh();
    }

    /**
     * Deliver what was bought in the app. The store knows who has paid, so it
     * does not matter who brings the receipt.
     *
     * @return array the positions of the paid receipts
     */
    public function deliver($name, array $receipts)
    {
        /** @var GooglePlay|AppStore $store */
        $store = $this->provider($name);
        $delivered = [];

        abort_unless($store->isReady(), 404);

        foreach (array_unique($receipts) as $i => $receipt) {
            [$purchase, $payment] = rescue(fn () => $store->read($receipt)) ?: [null, null];

            if ($payment?->status !== Purchase::STATUS_PAID) {
                continue;
            }

            $this->apply($name, $payment);

            // Not before it is saved. The app comes again if it fails.
            if ($purchase->fresh()->status === Purchase::STATUS_PAID) {
                rescue(fn () => $store->consume($purchase, $receipt));
                $delivered[] = $i;
            }
        }

        return $delivered;
    }

    /**
     * Google does not tell us on its own if it has returned the money.
     */
    public function checkRefunds()
    {
        $google = $this->provider('google');

        if ($google->isReady() && Purchase::where('provider', 'google')->where('status', Purchase::STATUS_PAID)
            ->where('paid_at', '>=', Carbon::now()->subDays(60))->exists()) {
            foreach ($google->refunds() as $payment) {
                $this->apply('google', $payment);
            }
        }
    }

    /**
     * Use the message of the provider. It can come more than once.
     */
    public function apply($name, ?Payment $payment)
    {
        if ($payment?->status === Purchase::STATUS_PAID) {
            $this->pay($name, $payment);
        } elseif ($payment?->status === Purchase::STATUS_REFUNDED) {
            $this->refund($name, $payment);
        }
    }

    /**
     * @return Stripe|PayPal|GooglePlay|AppStore
     */
    public function provider($name)
    {
        abort_unless(isset(static::PROVIDERS[$name]), 404);

        return app(static::PROVIDERS[$name]);
    }

    /**
     * Give the Solarion to the player, but only once.
     */
    protected function pay($name, Payment $payment)
    {
        $purchase = DB::transaction(function () use ($name, $payment) {
            $purchase = Purchase::where('provider', $name)->where('token', (string) $payment->token)->lockForUpdate()->first();

            if (! $purchase || $purchase->status !== Purchase::STATUS_OPEN) {
                return null;
            }

            if ($payment->amount !== $purchase->amount || $payment->currency !== $purchase->currency) {
                Log::error("The amount of the purchase {$purchase->id} is wrong.");

                return null;
            }

            $purchase->update([
                'status' => Purchase::STATUS_PAID,
                'payment' => $payment->payment,
                'paid_at' => Carbon::now(),
            ]);

            $user = User::whereKey($purchase->user_id)->lockForUpdate()->first();

            if (! $user) {
                Log::error("The purchase {$purchase->id} was paid, but the account is deleted.");

                return null;
            }

            $user->incrementSolarion($purchase->solarion);

            return $purchase->setRelation('user', $user);
        }, 3);

        if ($purchase) {
            rescue(fn () => $this->confirm($purchase));
        }
    }

    /**
     * The money was returned, so the Solarion is taken back.
     */
    protected function refund($name, Payment $payment)
    {
        DB::transaction(function () use ($name, $payment) {
            $purchase = $payment->payment
                ? Purchase::where('provider', $name)->where('payment', $payment->payment)->lockForUpdate()->first()
                : null;

            if ($purchase?->status !== Purchase::STATUS_PAID) {
                return;
            }

            $purchase->update(['status' => Purchase::STATUS_REFUNDED, 'refunded_at' => Carbon::now()]);

            User::whereKey($purchase->user_id)->lockForUpdate()->first()?->decrementSolarion($purchase->solarion);
        }, 3);
    }

    /**
     * Confirm the contract in the game and by mail.
     */
    protected function confirm(Purchase $purchase)
    {
        $user = $purchase->user;
        $values = ['count' => $purchase->solarion, 'price' => $purchase->price(), 'number' => $purchase->id];

        // The store sells it itself, so the price and the receipt come from there.
        $isStore = in_array($purchase->provider, ['google', 'apple'], true);

        $message = Message::create([
            'recipient_id' => $user->id,
            'message' => trans('messages.shop.message'.($isStore ? "_{$purchase->provider}" : ''), $values),
        ]);
        rescue(fn () => $user->notify(new MessageSended($message->id, false)));

        if ($isStore) {
            return;
        }

        $text = trans('messages.shop.mail.text', $values + [
            'user' => $user->username,
            'title' => setting('title'),
            'date' => $purchase->paid_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
            'tax' => trans('messages.shop.tax.'.config('game.shop.tax')),
            'terms' => route('terms'),
            'withdrawal' => route('withdrawal'),
            'seller' => implode("\n", array_filter(array_intersect_key(
                LegalController::details(), array_flip(['name', 'street', 'city', 'country', 'email'])
            ))),
        ]);

        $subject = trans('messages.shop.mail.subject', ['title' => setting('title')]);

        Mail::to($user->email)->send(new Letter($subject, [
            'image' => 'mail-shop',
            'title' => $subject,
            'lines' => preg_split('/\R{2,}/', $text),
            'button' => [trans('messages.play_now'), route('home')],
        ]));
    }

    protected function title(Purchase $purchase)
    {
        return trans('messages.shop.product', ['count' => $purchase->solarion, 'title' => setting('title')]);
    }
}
