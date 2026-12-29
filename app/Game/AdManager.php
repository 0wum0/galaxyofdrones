<?php

namespace App\Game;

use App\Http\Controllers\Web\LegalController;
use App\Models\AdView;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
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
        return config('game.ads.is_enabled')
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
            'reward' => (int) config('game.ads.reward'),
            'limit' => (int) config('game.ads.daily_limit'),
            'left' => $this->left($user),
        ];
    }

    /**
     * The player starts an ad.
     *
     * @return string
     */
    public function start(User $user)
    {
        abort_unless(static::isEnabled(), 404);

        if ($this->left($user) < 1) {
            throw new BadRequestHttpException();
        }

        // An ad which was not seen is worthless.
        AdView::where('user_id', $user->id)->whereNull('rewarded_at')->delete();

        return AdView::create(['user_id' => $user->id, 'token' => Str::random(40)])->token;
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

            if (! $view || $time < static::MIN_TIME || $time > static::MAX_TIME || $this->left($user) < 1) {
                throw new BadRequestHttpException();
            }

            $view->update(['rewarded_at' => Carbon::now()]);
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
