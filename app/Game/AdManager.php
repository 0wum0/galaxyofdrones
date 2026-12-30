<?php

namespace App\Game;

use App\Http\Controllers\Web\LegalController;
use App\Models\AdView;
use App\Models\HouseAd;
use App\Models\User;
use App\Support\AndroidApp;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Gives Solarion for ads which a player wants to see. The browser tells if the
 * ad was seen to the end, so the number per day has a limit.
 */
class AdManager
{
    /**
     * Nobody can see an ad faster, in seconds.
     */
    const MIN_TIME = 5;

    const MAX_TIME = 900;

    const KEEP_DAYS = 30;

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return static::isGoogleEnabled() || static::hasHouseAds();
    }

    /**
     * Are there ads of our own? They need no other service.
     *
     * @return bool
     */
    public static function hasHouseAds()
    {
        return config('game.ads.house_enabled')
            && ! Universe::isSeason()
            && HouseAd::where('is_enabled', true)->exists();
    }

    /**
     * @return bool
     */
    public static function isGoogleEnabled()
    {
        // Google does not allow these ads inside an app.
        return config('game.ads.is_enabled')
            && ! AndroidApp::isRequest()
            && preg_match('/^ca-pub-\d{10,20}$/', (string) config('game.ads.client'))
            && LegalController::isComplete()
            && ! Universe::isSeason();
    }

    /**
     * @return array
     */
    public function state(User $user)
    {
        return [
            'is_enabled' => static::isEnabled(),
            'has_google' => static::isGoogleEnabled(),
            'has_house' => static::hasHouseAds(),
            'reward' => (int) config('game.ads.reward'),
            'limit' => (int) config('game.ads.daily_limit'),
            'left' => $this->left($user),
        ];
    }

    /**
     * The player starts an ad.
     *
     * @param bool $isHouse an ad of our own
     *
     * @return array
     */
    public function start(User $user, $isHouse = false)
    {
        abort_unless($isHouse ? static::hasHouseAds() : static::isGoogleEnabled(), 404);

        if ($this->left($user) < 1) {
            throw new BadRequestHttpException();
        }

        $ad = $isHouse ? $this->choose($user) : null;

        // An ad which was not seen is worthless.
        AdView::where('user_id', $user->id)->whereNull('rewarded_at')->delete();

        $view = AdView::create(['user_id' => $user->id, 'token' => Str::random(40), 'house_ad_id' => $ad?->id]);

        return ['token' => $view->token, 'ad' => $ad ? [
            'image' => NewsManager::image($ad->image),
        ] + $ad->only('name', 'title', 'text', 'button', 'url', 'color', 'seconds') : null];
    }

    /**
     * Take a random ad, but not the last one again.
     *
     * @return HouseAd
     */
    protected function choose(User $user)
    {
        $last = AdView::where('user_id', $user->id)->whereNotNull('house_ad_id')->latest('id')->value('house_ad_id');
        $ads = HouseAd::where('is_enabled', true)->get();

        return $ads->where('id', '!=', $last)->whenEmpty(fn () => $ads)->random();
    }

    /**
     * The player wants to know more. We only count it, once for every ad.
     */
    public function click(User $user, $token)
    {
        $view = AdView::where('user_id', $user->id)->where('token', $token)->whereNotNull('house_ad_id')->firstOrFail();

        if (Cache::add("ad-click-{$view->id}", 1, static::MAX_TIME)) {
            HouseAd::whereKey($view->house_ad_id)->increment('clicks');
        }
    }

    /**
     * The player has seen the ad.
     */
    public function finish(User $user, $token)
    {
        abort_unless(static::isEnabled(), 404);

        DB::transaction(function () use ($user, $token) {
            /** @var User $user */
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $view = AdView::where('user_id', $user->id)->where('token', $token)->whereNull('rewarded_at')->first();
            $time = $view?->created_at->diffInSeconds(Carbon::now());

            $ad = $view?->house_ad_id ? HouseAd::find($view->house_ad_id) : null;
            $least = max(static::MIN_TIME, (int) $ad?->seconds - 1);

            if (! $view || $time < $least || $time > static::MAX_TIME || $this->left($user) < 1) {
                throw new BadRequestHttpException();
            }

            $view->update(['rewarded_at' => Carbon::now()]);
            $ad?->increment('views');
            $user->incrementSolarion((int) config('game.ads.reward'));
        });
    }

    /**
     * Delete the old views.
     */
    public function clearOld()
    {
        AdView::where('created_at', '<', Carbon::now()->subDays(static::KEEP_DAYS))->delete();
    }

    /**
     * How many ads can the player see today?
     *
     * @return int
     */
    protected function left(User $user)
    {
        $today = Carbon::now(config('game.admin_timezone'))->startOfDay()->setTimezone(config('app.timezone'));

        return max(0, (int) config('game.ads.daily_limit')
            - AdView::where('user_id', $user->id)->where('rewarded_at', '>=', $today)->count());
    }
}
